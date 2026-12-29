<?php

namespace App\Game;

use App\Models\PlayerDay;
use App\Models\User;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The numbers for the charts of the admin panel. Bots never count.
 */
class InsightManager
{
    /**
     * The days of the hours and the devices.
     */
    const DAYS = 14;

    const PATHS = ['warrior' => 'Krieger', 'trader' => 'Händler', 'explorer' => 'Entdecker'];

    /**
     * Constructor.
     */
    public function __construct(protected StatisticManager $statistics)
    {
    }

    /**
     * Get the minutes which all players have played every day.
     *
     * @return array
     */
    public function minutesPerDay($days)
    {
        return Universe::inMain(function () use ($days) {
            $today = $this->statistics->today();
            $seconds = PlayerDay::where('day', '>=', $today->subDays($days - 1)->toDateString())
                ->toBase()->selectRaw('day, sum(seconds) as total')->groupBy('day')->pluck('total', 'day');
            $result = [];

            for ($i = $days - 1; $i >= 0; --$i) {
                $day = $today->subDays($i);
                $result[$day->format('d.m.')] = (int) round(($seconds[$day->toDateString()] ?? 0) / 60);
            }

            return $result;
        });
    }

    /**
     * Get the play time of today and of the average player in seconds.
     *
     * @return array
     */
    public function today()
    {
        return Universe::inMain(function () {
            $query = PlayerDay::where('day', $this->statistics->today()->toDateString())->where('seconds', '>', 0);
            $seconds = (int) $query->sum('seconds');

            return ['seconds' => $seconds, 'average' => (int) round($seconds / max(1, $query->count()))];
        });
    }

    /**
     * Get the hours of the day with the average number of players.
     *
     * @return array
     */
    public function hours()
    {
        return Universe::inMain(function () {
            $since = $this->statistics->today()->subDays(static::DAYS - 1)->toDateString();
            $masks = PlayerDay::where('day', '>=', $since)->where('hours', '>', 0)->toBase()->get(['day', 'hours']);
            $days = max(1, $masks->unique('day')->count());
            $result = [];

            for ($hour = 0; $hour < 24; ++$hour) {
                $result["{$hour} Uhr"] = round($masks->filter(fn ($item) => $item->hours & (1 << $hour))->count() / $days, 1);
            }

            return $result;
        });
    }

    /**
     * Get the last device of the players.
     *
     * @return array
     */
    public function devices()
    {
        return Universe::inMain(function () {
            $counts = PlayerDay::where('day', '>=', $this->statistics->today()->subDays(29)->toDateString())
                ->whereNotNull('device')->orderBy('day')->toBase()->pluck('device', 'user_id')->countBy();

            return collect(PresenceManager::DEVICES)->mapWithKeys(fn ($title, $key) => [$title => $counts[$key] ?? 0])->all();
        });
    }

    /**
     * When was everybody here for the last time?
     *
     * @return array
     */
    public function activity()
    {
        return Universe::inMain(function () {
            $result = ['In 24 Stunden' => 0, 'In 7 Tagen' => 0, 'In 30 Tagen' => 0, 'Länger weg' => 0];
            $now = Carbon::now();

            foreach ($this->statistics->players()->get(['id', 'seen_at', 'last_login']) as $user) {
                $last = max($user->seen_at, $user->last_login);
                $days = $last ? $last->diffInDays($now) : PHP_INT_MAX;

                ++$result[$days < 1 ? 'In 24 Stunden' : ($days < 7 ? 'In 7 Tagen' : ($days < 30 ? 'In 30 Tagen' : 'Länger weg'))];
            }

            return $result;
        });
    }

    /**
     * @return array
     */
    public function alliances()
    {
        return Universe::inMain(fn () => [
            'In einer Allianz' => $this->statistics->players()->whereNotNull('alliance_id')->count(),
            'Allein' => $this->statistics->players()->whereNull('alliance_id')->count(),
        ]);
    }

    /**
     * @return array
     */
    public function paths()
    {
        return Universe::inMain(function () {
            $counts = $this->statistics->players()->toBase()
                ->selectRaw('technology_path, count(*) as total')->groupBy('technology_path')->pluck('total', 'technology_path');
            $result = [];

            foreach (static::PATHS as $key => $title) {
                $result[$title] = (int) ($counts[$key] ?? 0);
            }

            return $result + ['Noch keiner' => $this->statistics->players()->count() - array_sum($result)];
        });
    }

    /**
     * Get the players with the most hours, with the seconds and the days.
     *
     * @param int|null $days null for the whole time
     *
     * @return Collection
     */
    public function ranking($days = null, $limit = 10)
    {
        return Universe::inMain(function () use ($days, $limit) {
            $query = PlayerDay::query()->toBase()->groupBy('user_id')->selectRaw('user_id, sum(seconds) as total, count(*) as days');

            if ($days) {
                $rows = $query->where('day', '>=', $this->statistics->today()->subDays($days - 1)->toDateString())
                    ->having('total', '>', 0)->orderByDesc('total')->limit($limit)->get()->keyBy('user_id');
                $users = User::whereKey($rows->keys())->where('is_bot', false)->get();
            } else {
                $users = User::where('is_bot', false)->where('play_seconds', '>', 0)->orderByDesc('play_seconds')->limit($limit)->get();
                $rows = $query->whereIn('user_id', $users->modelKeys())->get()->keyBy('user_id');
            }

            return $users->map(fn (User $user) => [
                'user' => $user,
                'seconds' => (int) ($days ? $rows[$user->id]->total : $user->play_seconds),
                'days' => (int) ($rows[$user->id]->days ?? 0),
            ])->sortByDesc('seconds')->values();
        });
    }
}
