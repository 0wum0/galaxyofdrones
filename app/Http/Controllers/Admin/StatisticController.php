<?php

namespace App\Http\Controllers\Admin;

use App\Game\StatisticManager;
use App\Http\Controllers\Controller;
use App\Models\BattleLog;
use Illuminate\Http\Request;

class StatisticController extends Controller
{
    const PERIODS = [7, 30, 90];

    /**
     * Show how the game is played.
     */
    public function index(Request $request, StatisticManager $manager)
    {
        $days = (int) $request->query('tage');
        $days = in_array($days, static::PERIODS, true) ? $days : 30;
        $perDay = $manager->activePerDay($days);
        $since = $manager->since();
        [$new, $before] = $manager->registrations($days);

        return view('admin.statistics', [
            'days' => $days,
            'since' => $since,
            'isShort' => ! $since || $since->diffInDays(now()) < $days - 1,
            'stats' => [
                ['Heute gespielt', $manager->active(1), 'fa-user-clock', 'verschiedene Spieler'],
                ['In 7 Tagen', $manager->active(7), 'fa-calendar-week', 'verschiedene Spieler'],
                ['In 30 Tagen', $manager->active(30), 'fa-calendar-alt', 'verschiedene Spieler'],
                ['Neue Spieler', $new, 'fa-user-plus', "in {$days} Tagen, davor {$before}"],
            ],
            // The days before the first one would make it too small.
            'average' => array_sum($perDay) / max(1, min($days, $since ? round($since->diffInDays(now($since->timezone)->startOfDay())) + 1 : 1)),
            'charts' => [
                'Spieler pro Tag' => $perDay,
                'Neue Spieler pro Tag' => $manager->perDay($manager->players(), $days),
                'Kämpfe pro Tag' => $manager->perDay(BattleLog::query(), $days),
            ],
            'returning' => $manager->returning($days),
            'invitations' => $manager->invitations($days),
            'progress' => $manager->progress(),
            'steps' => $manager->tutorialSteps($days),
            'lost' => $manager->lostInTutorial(),
            'stages' => $manager->lostStages(),
            'usage' => $manager->usage(),
            'started' => $manager->players()->whereNotNull('started_at')->count(),
        ]);
    }
}
