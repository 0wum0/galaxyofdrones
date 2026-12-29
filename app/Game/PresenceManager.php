<?php

namespace App\Game;

use App\Models\PlayerDay;
use App\Models\Season;
use App\Models\User;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Knows who is playing and for how long. The open game asks the server every
 * few seconds, but only while it is visible.
 */
class PresenceManager
{
    /**
     * The seconds after which the time is written.
     */
    const INTERVAL = 30;

    /**
     * After a longer pause the player was not here.
     */
    const MAX_GAP = 120;

    /**
     * The player is shown as online for this time after the last sign.
     */
    const ONLINE = 180;

    const DEVICES = ['mobile' => 'Handy', 'tablet' => 'Tablet', 'desktop' => 'Computer'];

    /**
     * The player is here.
     */
    public function touch(User $user, $agent = '')
    {
        if ($user->is_bot || ! config('game.statistic.is_enabled') || ! Cache::add("presence-tick-{$user->id}", 1, static::INTERVAL - 2)) {
            return;
        }

        $now = Carbon::now();
        $last = (int) Cache::get("presence-last-{$user->id}");
        $gap = $now->timestamp - $last;
        $seconds = $last && $gap > 0 && $gap <= static::MAX_GAP ? $gap : 0;

        Cache::put("presence-last-{$user->id}", $now->timestamp, static::MAX_GAP * 2);

        $this->write($user, [
            'seconds' => DB::raw("seconds + {$seconds}"),
            'hours' => DB::raw('hours | '.$this->bit()),
            'device' => $this->device($agent),
        ], $seconds);
    }

    /**
     * The player has done something.
     */
    public function act(User $user)
    {
        if (! $user->is_bot && config('game.statistic.is_enabled')) {
            $this->write($user, ['actions' => DB::raw('actions + 1'), 'action_hours' => DB::raw('action_hours | '.$this->bit())]);
        }
    }

    protected function write(User $user, array $values, $seconds = 0)
    {
        app(StatisticManager::class)->visit($user);

        Universe::inMain(function () use ($user, $values, $seconds) {
            PlayerDay::where('user_id', $user->id)
                ->where('day', app(StatisticManager::class)->today()->toDateString())
                ->toBase()
                ->update($values);

            if ($seconds) {
                User::whereKey($user->id)->toBase()->update(['play_seconds' => DB::raw("play_seconds + {$seconds}")]);
            }
        });
    }

    protected function bit()
    {
        return 1 << (int) Carbon::now(config('game.admin_timezone'))->format('G');
    }

    public function device($agent)
    {
        if (preg_match('/ipad|tablet|android(?!.*mobile)/i', $agent)) {
            return 'tablet';
        }

        return preg_match('/mobile|iphone|android/i', $agent) ? 'mobile' : 'desktop';
    }

    public function isOnline(User $user)
    {
        return $user->seen_at !== null && $user->seen_at->diffInSeconds(Carbon::now()) < static::ONLINE;
    }

    /**
     * Get everybody who is playing now, also in the season.
     *
     * @return Collection
     */
    public function online()
    {
        $limit = Carbon::now()->subSeconds(static::ONLINE);
        $query = fn () => User::where('is_bot', false)->where('seen_at', '>', $limit)->pluck('seen_at', 'id');

        $main = Universe::inMain($query);
        $season = ($running = Season::running()) ? Universe::inSeason($running, $query) : collect();

        return Universe::inMain(function () use ($main, $season) {
            $days = PlayerDay::where('day', app(StatisticManager::class)->today()->toDateString())->get()->keyBy('user_id');

            return User::with('alliance')->whereKey($main->keys()->merge($season->keys())->unique())->orderBy('username')->get()
                ->map(fn (User $user) => [
                    'id' => $user->id,
                    'username' => $user->username,
                    'avatar' => $user->avatar(),
                    'level' => $user->level,
                    'alliance' => $user->alliance?->tag,
                    'is_season' => ($season[$user->id] ?? null) > ($main[$user->id] ?? null),
                    'device' => $days->get($user->id)?->device,
                    'today' => (int) $days->get($user->id)?->seconds,
                    'total' => (int) $user->play_seconds,
                ]);
        });
    }

    /**
     * Write a time like "3 Std. 20 Min.".
     *
     * @return string
     */
    public static function text($seconds)
    {
        $minutes = intdiv((int) $seconds, 60);

        return $minutes < 60
            ? "{$minutes} Min."
            : number_format(intdiv($minutes, 60), 0, ',', '.').' Std. '.($minutes % 60).' Min.';
    }
}
