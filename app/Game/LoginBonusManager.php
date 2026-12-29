<?php

namespace App\Game;

use App\Models\User;
use App\Support\Universe;
use Carbon\Carbon;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The daily reward. It grows with every day in a row, and a shield saves the
 * streak if the player misses a day.
 */
class LoginBonusManager
{
    /**
     * The calendar has four weeks, every week ends with a chest.
     */
    const DAYS = 28;

    const WEEK_DAYS = 7;

    /**
     * The energy and the experience of the weeks. Who stays longer keeps the
     * highest one.
     */
    const WEEK_FACTORS = [1, 1.25, 1.5, 2];

    /**
     * The solarion in the chests.
     */
    const CHEST_SOLARIONS = [1, 2, 2, 3];

    const MAX_SHIELDS = 2;

    /**
     * Nobody wants a message late in the evening.
     */
    const LAST_REMINDER_HOUR = 21;

    /**
     * Get everything the player sees.
     *
     * @return array
     */
    public function state(User $user)
    {
        $progress = $this->progress($user);
        $number = $this->number($progress);
        $day = ($number - 1) % static::DAYS + 1;
        $days = [];

        for ($i = 1; $i <= static::DAYS; ++$i) {
            $days[] = [
                'day' => $i,
                'is_claimed' => $i < $day || ($i == $day && $progress['is_claimed']),
                'is_claimable' => $i == $day && ! $progress['is_claimed'],
                'chest' => $this->isChest($i) ? intdiv($i, static::WEEK_DAYS) : 0,
                'reward' => $this->reward($user, $number - $day + $i),
            ];
        }

        return [
            'streak' => $progress['streak'],
            'record' => max($user->login_record, $progress['streak']),
            'lost_streak' => $progress['is_claimed'] || $progress['streak'] ? 0 : $user->login_streak,
            'shields' => $user->login_shields - $progress['used_shields'],
            'used_shields' => $progress['used_shields'],
            'max_shields' => static::MAX_SHIELDS,
            'day' => $day,
            'is_claimable' => ! $progress['is_claimed'],
            'days' => $days,
        ];
    }

    /**
     * Claim the reward of today.
     */
    public function claim(User $user)
    {
        app(TaskManager::class)->claim($user, 'is_enabled', function (User $user) {
            $progress = $this->progress($user);

            if ($progress['is_claimed']) {
                throw new BadRequestHttpException();
            }

            $number = $this->number($progress);
            $shields = $user->login_shields - $progress['used_shields'];

            return [
                'login_streak' => $number,
                'login_record' => max($user->login_record, $number),
                'login_shields' => $this->isChest($number) ? min(static::MAX_SHIELDS, $shields + 1) : $shields,
                'login_bonus_on' => $this->now()->toDateString(),
                'reward' => $this->reward($user, $number),
            ];
        });

        app(PassManager::class)->score($user);
        app(TaskManager::class)->track($user, TaskManager::LOGIN);
    }

    /**
     * Remind the players who would lose something. Without a streak nobody is
     * disturbed, so there are no messages anymore after a missed day.
     *
     * @return int
     */
    public function remind()
    {
        $now = $this->now();
        $today = $now->toDateString();

        if (Universe::isSeason() || ! config('game.task.is_enabled') || ! config('game.task.is_reminder_enabled')
            || $now->hour < (int) config('game.task.reminder_hour') || $now->hour > static::LAST_REMINDER_HOUR) {
            return 0;
        }

        $manager = app(PushManager::class);
        $users = User::whereKey($manager->wantedBy('daily'))
            ->where('login_streak', '>', 0)
            ->where('login_bonus_on', '<', $today)
            ->where(fn ($query) => $query->whereNull('login_reminded_on')->orWhere('login_reminded_on', '<', $today))
            ->get();
        $count = 0;

        foreach ($users as $user) {
            User::whereKey($user->id)->toBase()->update(['login_reminded_on' => $today]);

            $streak = $this->progress($user)['streak'];

            if (! $streak || $user->isOnVacation() || app(PresenceManager::class)->isOnline($user)) {
                continue;
            }

            $manager->notify($user, 'daily', trans('messages.reward.push_title'), trans('messages.reward.push_text', ['count' => $streak]));
            ++$count;
        }

        return $count;
    }

    /**
     * Get the days in a row and what they need today.
     *
     * @return array
     */
    protected function progress(User $user)
    {
        $today = $this->now()->startOfDay();
        $isClaimed = $user->login_bonus_on === $today->toDateString();
        $missed = $isClaimed || ! $user->login_bonus_on ? 0 : $this->missedDays($user, $today);
        $isAlive = $user->login_bonus_on && $missed <= $user->login_shields;

        return [
            'is_claimed' => $isClaimed,
            'streak' => $isAlive ? $user->login_streak : 0,
            // They are not wasted if they cannot save the streak anymore.
            'used_shields' => $isAlive ? $missed : 0,
        ];
    }

    /**
     * Get the number of the missed days, a vacation does not count.
     *
     * @return int
     */
    protected function missedDays(User $user, Carbon $today)
    {
        $timezone = config('game.admin_timezone');
        $first = Carbon::parse($user->login_bonus_on, $timezone)->addDay();
        $count = max(0, (int) round($first->diffInDays($today, false)));

        if ($count && $user->vacation_started_at && $user->vacation_until) {
            $start = $user->vacation_started_at->copy()->setTimezone($timezone)->startOfDay()->max($first);
            $end = $user->vacation_until->copy()->setTimezone($timezone)->startOfDay()->addDay()->min($today);
            $count -= max(0, (int) round($start->diffInDays($end, false)));
        }

        return max(0, $count);
    }

    /**
     * Get the day which is or was claimed today.
     *
     * @return int
     */
    protected function number(array $progress)
    {
        return max(1, $progress['is_claimed'] ? $progress['streak'] : $progress['streak'] + 1);
    }

    /**
     * @return bool
     */
    protected function isChest($number)
    {
        return $number % static::WEEK_DAYS === 0;
    }

    /**
     * Get the reward of a day in a row.
     *
     * @return array
     */
    protected function reward(User $user, $number)
    {
        $day = ($number - 1) % static::WEEK_DAYS + 1;
        $week = intdiv($number - 1, static::WEEK_DAYS);
        $factor = static::WEEK_FACTORS[min($week, count(static::WEEK_FACTORS) - 1)];

        return app(TaskManager::class)->reward(
            (150 + 50 * $user->level) * $day * $factor,
            20 * $day * $factor,
            $this->isChest($number) ? static::CHEST_SOLARIONS[$week % count(static::CHEST_SOLARIONS)] : 0
        );
    }

    /**
     * Get the time in the timezone of the game.
     *
     * @return Carbon
     */
    protected function now()
    {
        return Carbon::now(config('game.admin_timezone'));
    }
}
