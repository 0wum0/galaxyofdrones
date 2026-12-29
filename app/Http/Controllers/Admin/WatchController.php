<?php

namespace App\Http\Controllers\Admin;

use App\Game\WatchManager;
use App\Http\Controllers\Controller;
use App\Models\CheatCase;
use App\Models\CheatSignal;
use App\Models\PlayerDay;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WatchController extends Controller
{
    const ACTIONS = [
        'watch' => 'Weiter beobachten',
        'dismiss' => 'Unschuldig, Hinweise löschen',
        'warn' => 'Verwarnen',
        'ban_1' => '1 Tag sperren',
        'ban_3' => '3 Tage sperren',
        'ban_7' => '7 Tage sperren',
        'ban_30' => '30 Tage sperren',
        'ban' => 'Dauerhaft sperren',
    ];

    /**
     * The title and the explanation of the rules.
     */
    const RULES = [
        'clock' => ['fa-stopwatch', 'Wie eine Uhr', 'Viele Klicks im genau gleichen Abstand. Das schafft nur ein Programm.'],
        'speed' => ['fa-bolt', 'Zu schnell', 'Mehr Aktionen, als ein Mensch in so kurzer Zeit schafft.'],
        'script' => ['fa-robot', 'Ohne Spiel', 'Es kommen Befehle an, obwohl das Spiel in keinem Browser offen ist.'],
        'marathon' => ['fa-moon', 'Schläft nie', 'Aktionen in fast jeder Stunde des Tages.'],
        'probe' => ['fa-user-lock', 'Verbotene Türen', 'Sehr viele Anfragen, die nicht erlaubt sind. So sucht jemand nach Lücken.'],
        'accounts' => ['fa-user-friends', 'Zwei Konten', 'Zwei Spieler am selben Gerät. Können auch Geschwister sein.'],
        'feeding' => ['fa-hand-holding-usd', 'Fütterung', 'Ein Konto schickt dem anderen viel und bekommt fast nichts zurück.'],
        'farming' => ['fa-crosshairs', 'Absprache', 'Ein Konto verliert immer wieder gegen dasselbe andere.'],
        'market' => ['fa-store', 'Scheinhandel', 'Geschäfte zu extremen Preisen zwischen denselben zwei Spielern.'],
        'referral' => ['fa-user-plus', 'Falscher Freund', 'Der eingeladene Freund spielt am selben Gerät.'],
    ];

    /**
     * Show the suspicious players.
     */
    public function index(WatchManager $manager)
    {
        // The panel is German, also if the game is not.
        app()->setLocale('de');

        // Nobody in the team reads the case about the own account.
        $user = auth()->user();
        $isVisible = fn ($item) => $user->isAdmin() || $item->user_id !== $user->id;
        $cases = $manager->cases()->filter($isVisible)->values();
        $counts = CheatSignal::selectRaw('rule, count(*) as total')->groupBy('rule')->pluck('total', 'rule');
        $rules = collect(static::RULES)->mapWithKeys(fn ($rule, $key) => [$rule[1] => (int) ($counts[$key] ?? 0)])->sortDesc();

        return view('admin.watch', [
            'manager' => $manager,
            'cases' => $cases,
            'days' => PlayerDay::whereIn('user_id', $cases->pluck('user_id'))->orderByDesc('day')->get()->groupBy('user_id'),
            'rulesFound' => $rules->filter()->all(),
            'signals' => CheatSignal::with('user', 'other')->orderByDesc('updated_at')->limit(30)->get()->filter($isVisible),
            'closed' => CheatCase::with('user')->whereIn('status', [CheatCase::CLEAN, CheatCase::PUNISHED])
                ->orderByDesc('decided_at')->limit(30)->get()->filter($isVisible),
            'members' => User::whereKey(CheatCase::whereNotNull('decided_by')->pluck('decided_by'))->pluck('username', 'id'),
            'stats' => [
                ['Verdächtig', $manager->openCount(), 'fa-exclamation-triangle', 'warten auf deine Entscheidung'],
                ['Unter Beobachtung', $cases->count() - $manager->openCount(), 'fa-eye', 'leicht auffällig oder von dir markiert'],
                ['Hinweise', CheatSignal::where('updated_at', '>=', now()->subDays(7))->count(), 'fa-search', 'in den letzten 7 Tagen'],
                ['Bestraft', CheatCase::where('status', CheatCase::PUNISHED)->count(), 'fa-gavel', 'in den letzten 180 Tagen'],
            ],
        ]);
    }

    /**
     * Look for signs at once.
     */
    public function run(WatchManager $manager)
    {
        $manager->run();

        return back()->with('admin_success', 'Alles wurde neu geprüft.');
    }

    /**
     * Decide about a player.
     */
    public function update(Request $request, WatchManager $manager, CheatCase $case)
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(array_keys(static::ACTIONS))],
            'note' => 'nullable|string|max:255',
        ], [], ['action' => 'Entscheidung', 'note' => 'Begründung']);

        $manager->decide($case, $request->user(), $data['action'], $data['note'] ?? null);

        return back()->with('admin_success', "{$case->user->username}: ".static::ACTIONS[$data['action']].'.');
    }
}
