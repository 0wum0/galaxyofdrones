<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Starmap\Renderer;
use App\Game\EnemyManager;
use App\Game\InvasionManager;
use App\Game\StateManager;
use App\Game\TitanManager;
use App\Http\Controllers\Controller;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessageSended;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class ToolController extends Controller
{
    const TOOLS = [
        'vorgaenge' => ['Fällige Vorgänge abschließen', 'Schließt fertige Bauten, Forschungen, Produktionen und Flotten sofort ab.', 'fa-check-double'],
        'missionen' => ['Neue Missionen', 'Erzeugt für jeden Spieler eine neue Mission.', 'fa-tasks'],
        'expeditionen' => ['Neue Expeditionen', 'Erzeugt für jeden Spieler eine neue Expedition.', 'fa-compass'],
        'piraten' => ['Neue Piraten', 'Lässt bei jedem aktiven Spieler ein Piratennest auftauchen, wenn er noch Platz dafür hat.', 'fa-skull-crossbones'],
        'schwarm' => ['Schwarm-Invasion starten', 'Lässt sofort Schwarmnester bei allen aktiven Spielern auftauchen, wenn gerade keine Invasion läuft.', 'fa-bug'],
        'titan' => ['Titan rufen', 'Startet den Event-Abend sofort: Der Titan greift alle an, wenn er nicht schon da ist.', 'fa-dragon'],
        'rangliste' => ['Rangliste aktualisieren', 'Berechnet die Rangliste neu.', 'fa-trophy'],
        'neuberechnen' => ['Planeten neu berechnen', 'Berechnet Lager, Abbau und Energie aller Spieler aus ihren Gebäuden.', 'fa-calculator'],
        'karte' => ['Sternenkarte neu zeichnen', 'Löscht die gespeicherten Kartenbilder. Sie entstehen beim Ansehen neu.', 'fa-map'],
        'cache' => ['Zwischenspeicher leeren', 'Hilft, wenn alte Texte oder Werte angezeigt werden.', 'fa-broom'],
    ];

    const LOG_BYTES = 262144;

    /**
     * Show the tools.
     */
    public function index()
    {
        return view('admin.tools', [
            'tools' => static::TOOLS,
            'log' => $this->log(),
            'recipientCount' => $this->recipients()->whereKeyNot(auth()->id())->count(),
            'botCount' => User::where('is_bot', true)->count(),
        ]);
    }

    /**
     * Run a tool.
     */
    public function run(Renderer $renderer, StateManager $stateManager, $tool)
    {
        abort_unless(isset(static::TOOLS[$tool]), 404);

        @set_time_limit(300);

        match ($tool) {
            'vorgaenge' => Artisan::call('game:tick'),
            'missionen' => Artisan::call('mission:generate'),
            'expeditionen' => Artisan::call('expedition:generate'),
            'piraten' => app(EnemyManager::class)->spawnAll(),
            'schwarm' => app(InvasionManager::class)->start(),
            'titan' => app(TitanManager::class)->start(),
            'rangliste' => Artisan::call('rank:update'),
            'neuberechnen' => $stateManager->syncAll(),
            'karte' => $renderer->clear(),
            'cache' => Artisan::call('cache:clear'),
        };

        return back()->with('admin_success', static::TOOLS[$tool][0].': erledigt.');
    }

    /**
     * Send a message to all players.
     */
    public function message(Request $request)
    {
        $data = $request->validate(['message' => 'required|string|max:10000'], [], ['message' => 'Nachricht']);
        $count = 0;
        // The administrator does not have to play the season.
        $senderId = User::whereKey($request->user()->id)->value('id');

        @set_time_limit(300);

        $this->recipients()
            ->chunkById(200, function ($users) use ($request, $senderId, $data, &$count) {
                foreach ($users as $user) {
                    $message = Message::create([
                        'sender_id' => $senderId,
                        'recipient_id' => $user->id,
                        'message' => $data['message'],
                    ]);

                    $isSender = $user->is($request->user());
                    $user->notify(new MessageSended($message->id, ! $isSender));
                    $count += $isSender ? 0 : 1;
                }
            });

        if (! $count) {
            return back()->with('admin_error', 'Außer dir gibt es noch keinen echten Spieler. Die Nachricht liegt nur in deinem eigenen Postfach.');
        }

        return back()->with('admin_success', "Die Nachricht wurde an {$count} Spieler geschickt. Eine Kopie liegt in deinem Postfach.");
    }

    /**
     * Give something to all players.
     */
    public function gift(Request $request)
    {
        $data = $request->validate([
            'energy' => 'nullable|integer|min:0|max:4000000000',
            'solarion' => 'nullable|integer|min:0|max:1000000',
        ], [], ['energy' => 'Energie', 'solarion' => 'Solarion']);

        $count = 0;

        @set_time_limit(300);

        User::whereNotNull('started_at')->where('is_bot', false)->select('id')->chunkById(200, function ($users) use ($data, &$count) {
            foreach ($users as $item) {
                DB::transaction(function () use ($item, $data) {
                    $user = User::lockForUpdate()->find($item->id);

                    $user?->update([
                        'energy' => $user->energy + (int) ($data['energy'] ?? 0),
                        'solarion' => $user->solarion + (int) ($data['solarion'] ?? 0),
                        'last_energy_changed' => Carbon::now(),
                    ]);
                });

                ++$count;
            }
        });

        return back()->with('admin_success', "{$count} Spieler haben das Geschenk bekommen.");
    }

    /**
     * Everyone who can read a message. The bots can't, the sender gets a copy.
     */
    protected function recipients()
    {
        return User::where('is_enabled', true)->where('is_bot', false);
    }

    /**
     * Get the last messages of the log.
     *
     * @return array
     */
    protected function log()
    {
        $files = glob(storage_path('logs/laravel*.log')) ?: [];

        if (! $files) {
            return [];
        }

        usort($files, fn ($first, $second) => filemtime($second) <=> filemtime($first));

        $size = filesize($files[0]);
        $content = (string) file_get_contents($files[0], false, null, max(0, $size - static::LOG_BYTES));

        preg_match_all('/^\[(\d{4}-\d\d-\d\d[T ]\d\d:\d\d:\d\d)[^\]]*\] \w+\.(\w+): (.*)$/m', $content, $matches, PREG_SET_ORDER);

        return array_map(fn ($match) => [
            'time' => Carbon::parse($match[1], 'UTC')->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i:s'),
            'level' => $match[2],
            'message' => mb_strimwidth(mb_scrub($match[3]), 0, 400, '…'),
        ], array_slice(array_reverse($matches), 0, 50));
    }
}
