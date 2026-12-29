<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Message;
use App\Models\Season;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Notifications\ReturnReminder;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A friendly message with a gift for the players who have been away for some
 * days. Only for those who have agreed, and never more than two for an absence.
 */
class ReturnManager
{
    /**
     * Nobody wants to get a message at night.
     */
    const FIRST_HOUR = 10;

    const LAST_HOUR = 20;

    /**
     * The server does not have to send all emails at once.
     */
    const LIMIT = 20;

    /**
     * The energy of the gift for each level and each message.
     */
    const ENERGY = 1000;

    /**
     * Beginners have enough to read.
     */
    const ASK_LEVEL = 2;

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return config('game.return.is_enabled') && ! Universe::isSeason();
    }

    /**
     * Write to the players who are due.
     *
     * @return int
     */
    public function run()
    {
        $hour = Carbon::now(config('game.admin_timezone'))->hour;

        if (! static::isEnabled() || $hour < static::FIRST_HOUR || $hour >= static::LAST_HOUR) {
            return 0;
        }

        // Two cronjobs at the same time must not write twice.
        return (int) Cache::lock('returns', 300)->get(function () {
            $devices = app(PushManager::class)->wantedBy('return');
            $count = 0;

            foreach ($this->days() as $stage => $days) {
                $since = Carbon::now()->subDays($days);
                $users = User::where('return_stage', $stage)
                    ->where('is_bot', false)
                    ->where('is_enabled', true)
                    ->whereNotNull('started_at')
                    ->where('last_login', '<=', $since)
                    ->where(fn ($query) => $query->whereNull('seen_at')->orWhere('seen_at', '<=', $since))
                    ->where(fn ($query) => $query->whereNull('vacation_until')->orWhere('vacation_until', '<', $since))
                    ->where(fn ($query) => $query
                        ->where(fn ($query) => $query->whereNotNull('return_consent_at')->whereNotNull('email_verified_at'))
                        ->orWhereIn('id', $devices))
                    // Whoever has not come back after the first message has some time.
                    ->where(fn ($query) => $query->whereNull('return_sent_at')->orWhere('return_sent_at', '<=', Carbon::now()->subDay()))
                    ->orderBy('id')
                    ->limit(static::LIMIT)
                    ->get()
                    ->reject(fn (User $user) => $this->isInSeason($user, $since));

                foreach ($users as $user) {
                    $this->remind($user, $stage + 1, in_array($user->id, $devices));
                    ++$count;
                }
            }

            return $count;
        });
    }

    /**
     * Get the gift for the number of the message.
     *
     * @return array
     */
    public function gift(User $user, $stage)
    {
        return [
            'energy' => static::ENERGY * max(1, $user->level) * $stage,
            'solarion' => (int) config('game.return.solarion') * $stage,
        ];
    }

    /**
     * The player is back and gets the gift.
     *
     * @return array|null
     */
    public function claim(User $user)
    {
        if (Universe::isSeason() || ! $user->return_stage) {
            return null;
        }

        return DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();

            // Another tab was faster.
            if (! $user->return_stage) {
                return null;
            }

            $gift = $this->gift($user, $user->return_stage);

            $user->update([
                'energy' => $user->energy + $gift['energy'],
                'last_energy_changed' => Carbon::now(),
                'solarion' => $user->solarion + $gift['solarion'],
                'return_stage' => 0,
                'return_sent_at' => null,
            ]);

            $message = Message::create([
                'recipient_id' => $user->id,
                'message' => trans('messages.return.message', $this->format($user, $gift)),
            ]);

            $user->notify(new MessageSended($message->id, false));
            event(new UserUpdated($user->id));

            return $gift;
        });
    }

    /**
     * Should the game ask for the consent? It is only asked once.
     *
     * @return bool
     */
    public function canAsk(User $user)
    {
        return static::isEnabled() && ! $user->return_asked_at && ! $user->return_consent_at
            && $user->email_verified_at && $user->level >= static::ASK_LEVEL;
    }

    /**
     * Save the answer.
     */
    public function answer(User $user, $isAccepted)
    {
        User::whereKey($user->id)->update([
            'return_consent_at' => $isAccepted ? ($user->return_consent_at ?? Carbon::now()) : null,
            'return_asked_at' => $user->return_asked_at ?? Carbon::now(),
        ]);
    }

    /**
     * Get the days of absence for each message.
     *
     * @return array
     */
    protected function days()
    {
        $first = max(2, (int) config('game.return.first_days'));

        return [$first, max($first + 2, (int) config('game.return.second_days'))];
    }

    protected function remind(User $user, $stage, $hasDevice)
    {
        // A broken mail server must not lead to endless attempts.
        User::whereKey($user->id)->toBase()->update(['return_stage' => $stage, 'return_sent_at' => Carbon::now()]);

        $values = $this->format($user, $this->gift($user, $stage));

        if ($hasDevice) {
            app(PushManager::class)->notify($user, 'return', trans('messages.return.push', $values), trans('messages.return.push_text', $values));
        }

        if ($user->return_consent_at && $user->email_verified_at) {
            try {
                $user->notifyNow(new ReturnReminder($stage, $values));
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * The player can be active in the other galaxy.
     *
     * @return bool
     */
    protected function isInSeason(User $user, Carbon $since)
    {
        $season = Season::running();

        return $season && Universe::inSeason($season, fn () => User::whereKey($user->id)->where('seen_at', '>', $since)->exists());
    }

    protected function format(User $user, array $gift)
    {
        $number = fn ($value) => number_format($value, 0, ',', app()->getLocale() === 'de' ? '.' : ',');

        return ['name' => $user->username, 'energy' => $number($gift['energy']), 'solarion' => $number($gift['solarion'])];
    }
}
