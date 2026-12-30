<?php

namespace App\Game;

use App\Models\BattleLog;
use App\Models\BattleShare;
use App\Models\Planet;
use App\Models\PlayerDay;
use App\Models\Referral;
use App\Models\User;
use App\Models\UserActivity;
use App\Support\Universe;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Shows how the game is played. It only stores the days on which a player was
 * there, everything else is counted out of the tables of the game.
 */
class StatisticManager
{
    /**
     * The days are deleted after this time.
     */
    const KEEP_DAYS = 100;

    /**
     * Does a new player come back after this number of days?
     */
    const RETURN_DAYS = [1, 3, 7, 14, 30];

    const LEVELS = [3, 5, 10, 15, 20];

    /**
     * Remember that the player is here today.
     */
    public function visit(User $user)
    {
        if ($user->is_bot || ! config('game.statistic.is_enabled')) {
            return;
        }

        $day = $this->today()->toDateString();

        // The game asks every few seconds, the database is only needed once.
        if (Cache::add("player-day-{$user->id}-{$day}", 1, 86400)) {
            Universe::inMain(fn () => PlayerDay::insertOrIgnore(['user_id' => $user->id, 'day' => $day]));
        }
    }

    /**
     * Delete the old days.
     */
    public function clear()
    {
        PlayerDay::where('day', '<', $this->today()->subDays(static::KEEP_DAYS)->toDateString())->delete();
    }

    /**
     * Get the first day with data.
     *
     * @return CarbonImmutable|null
     */
    public function since()
    {
        $day = PlayerDay::min('day');

        return $day ? CarbonImmutable::parse($day, config('game.admin_timezone')) : null;
    }

    /**
     * Count the different players of the last days.
     *
     * @return int
     */
    public function active($days)
    {
        return PlayerDay::where('day', '>=', $this->today()->subDays($days - 1)->toDateString())
            ->distinct()
            ->count('user_id');
    }

    /**
     * Get the number of the players of every day.
     *
     * @return array
     */
    public function activePerDay($days)
    {
        $counts = PlayerDay::where('day', '>=', $this->today()->subDays($days - 1)->toDateString())
            ->toBase()
            ->selectRaw('day, count(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $result = [];

        foreach ($this->days($days) as $day) {
            $result[$day->format('d.m.')] = (int) ($counts[$day->toDateString()] ?? 0);
        }

        return $result;
    }

    /**
     * Count the items by the day.
     *
     * @return array
     */
    public function perDay($query, $days)
    {
        $timezone = config('game.admin_timezone');
        $result = [];

        foreach ($this->days($days) as $day) {
            $result[$day->format('d.m.')] = 0;
        }

        // The hours are enough for the timezone and keep the result small.
        $hour = DB::getDriverName() === 'sqlite'
            ? "strftime('%Y-%m-%d %H:00:00', created_at)"
            : "DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00')";

        $rows = $query->where('created_at', '>=', $this->start($days))
            ->toBase()
            ->selectRaw("{$hour} as created_hour, count(*) as total")
            ->groupBy('created_hour')
            ->get();

        foreach ($rows as $row) {
            $day = CarbonImmutable::parse($row->created_hour, 'UTC')->setTimezone($timezone)->format('d.m.');

            if (isset($result[$day])) {
                $result[$day] += (int) $row->total;
            }
        }

        return $result;
    }

    /**
     * How many of the new players were here again after some days? A player
     * only counts if the registration is long enough ago.
     *
     * @return array
     */
    public function returning($days)
    {
        $since = $this->since();
        $result = [];

        if (! $since) {
            return $result;
        }

        $timezone = config('game.admin_timezone');
        $start = max($this->start($days), $since->setTimezone('UTC'));
        $last = PlayerDay::query()->toBase()->selectRaw('user_id, max(day) as day')->groupBy('user_id')->pluck('day', 'user_id');

        $players = $this->players()->where('created_at', '>=', $start)->toBase()->get(['id', 'created_at'])
            ->map(fn ($user) => [
                'registered' => CarbonImmutable::parse($user->created_at, 'UTC')->setTimezone($timezone)->startOfDay(),
                'last' => $last[$user->id] ?? null,
            ]);

        foreach (static::RETURN_DAYS as $count) {
            // Today is not over, so the player could still come.
            $old = $players->filter(fn ($player) => $player['registered']->addDays($count)->lt($this->today()));

            $result[$count] = [
                'total' => $old->count(),
                'count' => $old->filter(
                    fn ($player) => $player['last'] && $player['last'] >= $player['registered']->addDays($count)->toDateString()
                )->count(),
            ];
        }

        return $result;
    }

    /**
     * How far do the players get?
     *
     * @return array
     */
    public function progress()
    {
        $started = fn () => $this->players()->whereNotNull('started_at');

        $steps = [
            'Konto angelegt' => $this->players()->count(),
            'Ersten Planeten bezogen' => $started()->count(),
            'Einführung geschafft' => $started()->where('tutorial_step', '>=', count(TaskManager::TUTORIAL))->count(),
            'Geschichte begonnen' => $started()->whereNotNull('campaign_step')->count(),
            'Geschichte zu Ende gespielt' => $started()
                ->where('campaign_step', '>=', count(CampaignManager::CHAPTERS) * CampaignManager::STEP_COUNT)->count(),
        ];

        foreach (static::LEVELS as $level) {
            // The level is rounded down, so the experience is compared.
            $steps["Stufe {$level} erreicht"] = $started()
                ->where('experience', '>=', (($level - 1) / config('game.user.level_factor')) ** 2)
                ->count();
        }

        return $steps;
    }

    /**
     * At which step of the introduction are the players who do not play any
     * more?
     *
     * @return array|null
     */
    public function lostInTutorial()
    {
        // Before that nobody knows who is still playing.
        if (! $this->since()?->lte($this->today()->subDays(6))) {
            return null;
        }

        $counts = $this->players()
            ->whereNotNull('started_at')
            ->where('started_at', '<', $this->start(7))
            ->where('tutorial_step', '<', count(TaskManager::TUTORIAL))
            ->whereNotIn('id', PlayerDay::where('day', '>=', $this->today()->subDays(6)->toDateString())->select('user_id'))
            ->toBase()
            ->selectRaw('tutorial_step, count(*) as total')
            ->groupBy('tutorial_step')
            ->pluck('total', 'tutorial_step');

        $titles = app(TaskManager::class)->tutorialTitles();
        $result = [];

        foreach ($titles as $step => $title) {
            if (! empty($counts[$step])) {
                $result[($step + 1).'. '.$title] = (int) $counts[$step];
            }
        }

        return $result;
    }

    /**
     * Where in the game were the players who do not play any more?
     *
     * @return array|null
     */
    public function lostStages()
    {
        if (! $this->since()?->lte($this->today()->subDays(6))) {
            return null;
        }

        $last = PlayerDay::query()->toBase()->selectRaw('user_id, max(day) as day')->groupBy('user_id')->pluck('day', 'user_id');
        $limit = $this->today()->subDays(6)->toDateString();

        $players = $this->players()
            ->where('created_at', '<', $this->start(7))
            ->get()
            ->filter(fn (User $user) => ($last[$user->id] ?? '') < $limit);

        $planets = Planet::whereIn('user_id', $players->modelKeys())->toBase()
            ->selectRaw('user_id, count(*) as total')->groupBy('user_id')->pluck('total', 'user_id');
        $result = array_fill_keys([
            'Ohne eigenen Planeten', 'In der Einführung', 'Kurz nach einem verlorenen Angriff',
            'Vor dem zweiten Planeten', 'Mehrere Planeten, ohne Allianz', 'Mehrere Planeten, mit Allianz',
        ], 0);

        foreach ($players as $user) {
            ++$result[match (true) {
                ! $user->started_at => 'Ohne eigenen Planeten',
                $user->tutorial_step < array_search(TaskManager::LONG_STEPS[0], array_keys(TaskManager::TUTORIAL), true) => 'In der Einführung',
                $this->wasBeaten($user, $last[$user->id] ?? null) => 'Kurz nach einem verlorenen Angriff',
                ($planets[$user->id] ?? 0) < 2 => 'Vor dem zweiten Planeten',
                ! $user->alliance_id => 'Mehrere Planeten, ohne Allianz',
                default => 'Mehrere Planeten, mit Allianz',
            }];
        }

        return array_filter($result);
    }

    /**
     * Has the player lost a planet or a battle in the last days?
     *
     * @return bool
     */
    protected function wasBeaten(User $user, $day)
    {
        if (! $day) {
            return false;
        }

        $end = CarbonImmutable::parse($day, config('game.admin_timezone'))->addDay()->setTimezone('UTC');

        return BattleLog::where('defender_id', $user->id)
            ->where('type', '!=', BattleLog::TYPE_SCOUT)
            ->where('winner', BattleLog::WINNER_ATTACKER)
            // The last battle often happens while the player is away.
            ->whereBetween('created_at', [$end->subDays(3), $end->addDays(2)])
            ->exists();
    }

    /**
     * How many of the new players have done each step of the introduction?
     *
     * @return array
     */
    public function tutorialSteps($days)
    {
        $counts = $this->players()
            ->whereNotNull('started_at')
            ->where('started_at', '>=', $this->start($days))
            ->toBase()
            ->selectRaw('tutorial_step, count(*) as total')
            ->groupBy('tutorial_step')
            ->pluck('total', 'tutorial_step');

        $result = ['Ersten Planeten bezogen' => (int) $counts->sum()];

        foreach (app(TaskManager::class)->tutorialTitles() as $step => $title) {
            $result[($step + 1).'. '.$title] = (int) $counts->filter(fn ($total, $reached) => $reached > $step)->sum();
        }

        return $result;
    }

    /**
     * How many players have used the parts of the game?
     *
     * @return array
     */
    public function usage()
    {
        $counts = UserActivity::whereIn('user_id', $this->players()->select('id'))
            ->toBase()
            ->selectRaw('type, count(*) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $result = [];

        foreach ([
            TaskManager::BUILD => 'Bauen und ausbauen',
            TaskManager::TRAIN => 'Drohnen herstellen',
            TaskManager::TRANSMUTE => 'Energie gewinnen',
            TaskManager::TRADE => 'Handelsflüge',
            TaskManager::SCOUT => 'Spionieren',
            TaskManager::ATTACK => 'Angreifen',
            TaskManager::MISSION => 'Missionen',
            TaskManager::EXPEDITION => 'Expeditionen',
            TaskManager::PIRATE => 'Piraten bekämpfen',
            TaskManager::BOSS => 'Weltraumbosse',
            TaskManager::CAMPAIGN => 'Endgegner der Geschichte',
            TaskManager::MARKET => 'Marktplatz',
            TaskManager::LOGIN => 'Tägliche Belohnung',
        ] as $type => $title) {
            $result[$title] = (int) ($counts[$type] ?? 0);
        }

        $result['Allianz'] = $this->players()->whereNotNull('alliance_id')->count();

        arsort($result);

        return $result;
    }

    /**
     * What do the invitations and the shared battles bring?
     *
     * @return array
     */
    public function invitations($days)
    {
        $start = $this->start($days);
        $friends = fn () => Referral::where('created_at', '>=', $start);
        $shares = BattleShare::where('created_at', '>=', $start);

        return [
            'Neue Spieler über Einladungen' => $friends()->count(),
            'davon spielen mit eigenem Planeten' => $friends()->whereHas('friend', fn ($query) => $query->whereNotNull('started_at'))->count(),
            'Geteilte Schlachten' => (clone $shares)->count(),
            'Aufrufe dieser Schlachten' => (int) $shares->sum('views'),
        ];
    }

    /**
     * Get the new players and those of the time before.
     *
     * @return array
     */
    public function registrations($days)
    {
        $start = $this->start($days);

        return [
            $this->players()->where('created_at', '>=', $start)->count(),
            $this->players()->where('created_at', '<', $start)->where('created_at', '>=', $this->start($days * 2))->count(),
        ];
    }

    /**
     * Get the real players.
     */
    public function players()
    {
        return User::where('is_bot', false);
    }

    public function today()
    {
        return CarbonImmutable::now(config('game.admin_timezone'))->startOfDay();
    }

    /**
     * Get the begin of the first of the last days.
     */
    protected function start($days)
    {
        return $this->today()->subDays($days - 1)->setTimezone('UTC');
    }

    protected function days($days)
    {
        return array_map(fn ($i) => $this->today()->subDays($i), range($days - 1, 0));
    }
}
