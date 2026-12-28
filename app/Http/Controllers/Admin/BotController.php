<?php

namespace App\Http\Controllers\Admin;

use App\Game\BotManager;
use App\Http\Controllers\Controller;
use App\Models\Planet;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BotController extends Controller
{
    const SKILLS = [
        BotManager::SKILL_BEGINNER => 'Anfänger',
        BotManager::SKILL_ADVANCED => 'Fortgeschritten',
        BotManager::SKILL_EXPERT => 'Profi',
    ];

    const BEHAVIORS = [
        BotManager::BEHAVIOR_PEACEFUL => 'Friedlich',
        BotManager::BEHAVIOR_BALANCED => 'Ausgewogen',
        BotManager::BEHAVIOR_AGGRESSIVE => 'Aggressiv',
    ];

    const LEVELS = [
        0 => 'Neu (nur Kommandozentrale)',
        3 => 'Ausgebaut (Gebäude Stufe 3)',
        6 => 'Stark (Gebäude Stufe 6)',
        10 => 'Voll ausgebaut (Gebäude Stufe 10)',
    ];

    const MAX_COUNT = 25;

    /**
     * New players need planets, too.
     */
    const RESERVED_PLANETS = 20;

    /**
     * Show the bots.
     */
    public function index()
    {
        return view('admin.bots', [
            'bots' => User::where('is_bot', true)->withCount('planets', 'movements')->orderByDesc('experience')->paginate(50),
            'free' => Planet::starter()->count(),
        ]);
    }

    /**
     * Create the bots.
     */
    public function store(Request $request, BotManager $manager)
    {
        $data = $request->validate([
            'count' => 'required|integer|min:1|max:'.static::MAX_COUNT,
            'skill' => ['required', Rule::in(array_merge(['0'], array_keys(static::SKILLS)))],
            'behavior' => ['required', Rule::in(array_merge(['0'], array_keys(static::BEHAVIORS)))],
            'level' => ['required', Rule::in(array_keys(static::LEVELS))],
        ], [], ['count' => 'Anzahl', 'skill' => 'Können', 'behavior' => 'Verhalten', 'level' => 'Startpunkt']);

        $free = max(0, Planet::starter()->count() - static::RESERVED_PLANETS);

        if ($data['count'] > $free) {
            return back()->withInput()->with('admin_error', "Es sind nur noch {$free} Startplaneten für Bots frei. Für neue Spieler bleiben immer ".static::RESERVED_PLANETS.' übrig.');
        }

        @set_time_limit(300);

        $count = 0;

        for ($i = 0; $i < $data['count']; ++$i) {
            $bot = $manager->create(
                (int) $data['skill'] ?: array_rand(static::SKILLS),
                (int) $data['behavior'] ?: array_rand(static::BEHAVIORS),
                (int) $data['level']
            );

            $count += $bot ? 1 : 0;
        }

        return redirect()->route('admin_bots')->with('admin_success', $count === 1 ? 'Ein Bot wurde erstellt.' : "{$count} Bots wurden erstellt.");
    }

    /**
     * Let all bots play now.
     */
    public function run(BotManager $manager)
    {
        if (! config('game.bot.is_enabled')) {
            return back()->with('admin_error', 'Die Bots sind in den Einstellungen ausgeschaltet.');
        }

        @set_time_limit(120);

        return back()->with('admin_success', "{$manager->run(100, 25, true)} Bots haben gespielt.");
    }

    /**
     * Change the selected bots.
     */
    public function update(Request $request, $action)
    {
        abort_unless(in_array($action, ['pausieren', 'fortsetzen', 'aendern', 'loeschen']), 404);

        $data = $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer',
            'skill' => ['nullable', Rule::in(array_keys(static::SKILLS))],
            'behavior' => ['nullable', Rule::in(array_keys(static::BEHAVIORS))],
        ], ['ids.required' => 'Wähle zuerst mindestens einen Bot aus.']);

        @set_time_limit(300);

        $bots = User::where('is_bot', true)->whereKey($data['ids'])->get();

        foreach ($bots as $bot) {
            match ($action) {
                'pausieren' => $bot->update(['is_enabled' => false]),
                'fortsetzen' => $bot->forceFill(['is_enabled' => true, 'bot_next_at' => Carbon::now()])->save(),
                'aendern' => $bot->forceFill(array_filter([
                    'bot_skill' => $data['skill'] ?? null,
                    'bot_behavior' => $data['behavior'] ?? null,
                ]))->save(),
                'loeschen' => $bot->delete(),
            };
        }

        $text = ['pausieren' => 'pausiert', 'fortsetzen' => 'fortgesetzt', 'aendern' => 'geändert', 'loeschen' => 'gelöscht'][$action];

        return redirect()->route('admin_bots')->with('admin_success', "Bots {$text}: {$bots->count()}");
    }
}
