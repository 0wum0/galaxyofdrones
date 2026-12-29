<?php

namespace App\Game;

use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Movement;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Protects the planets of the players on vacation. In return they produce
 * nothing and the player cannot play. The vacations belong to the main game.
 */
class VacationManager
{
    /**
     * Nobody can hide right after an own attack.
     */
    const PEACE_HOURS = 24;

    /**
     * The player is reminded so many hours before the end.
     */
    const REMIND_HOURS = 24;

    /**
     * Is the vacation possible in this galaxy?
     *
     * @return bool
     */
    public function isEnabled()
    {
        return config('game.vacation.is_enabled') && ! Universe::isSeason();
    }

    /**
     * Get the reason why the player cannot go on vacation.
     *
     * @return string|null
     */
    public function obstacle(User $user)
    {
        if (! $this->isEnabled() || ! $user->isStarted() || $user->isOnVacation()) {
            return trans('messages.vacation.disabled');
        }

        $next = $user->vacation_until?->copy()->addDays((int) config('game.vacation.pause_days'));

        if ($next?->isFuture()) {
            return trans('messages.vacation.pause', ['datetime' => $this->format($next)]);
        }

        // The freighters of the market belong to the trade guild.
        if ($user->movements()->where('type', '!=', Movement::TYPE_DELIVERY)->exists()) {
            return trans('messages.vacation.has_fleets');
        }

        $isThreatened = Movement::where('user_id', '!=', $user->id)
            ->whereIn('type', [Movement::TYPE_SCOUT, Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])
            ->whereHas('end', fn ($query) => $query->where('user_id', $user->id))
            ->exists();

        if ($isThreatened) {
            return trans('messages.vacation.is_threatened');
        }

        $hasAttacked = $user->attackBattleLogs()
            ->whereNotNull('defender_id')
            ->where('type', '!=', BattleLog::TYPE_SCOUT)
            ->where('created_at', '>', Carbon::now()->subHours(static::PEACE_HOURS))
            ->exists();

        return $hasAttacked ? trans('messages.vacation.has_attacked', ['hours' => static::PEACE_HOURS]) : null;
    }

    /**
     * Start the vacation.
     *
     * @throws ValidationException
     */
    public function start(User $user, int $days)
    {
        DB::transaction(function () use ($user, $days) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();

            if ($obstacle = $this->obstacle($user)) {
                throw ValidationException::withMessages(['days' => $obstacle]);
            }

            $now = Carbon::now();

            // Everything which has been produced until now belongs to the player.
            foreach ($user->planets()->with('stocks')->get() as $planet) {
                foreach ($planet->stocks->where('resource_id', $planet->resource_id) as $stock) {
                    $stock->setRelation('planet', $planet->setRelation('user', $user));
                    $stock->update(['quantity' => $stock->quantity, 'last_quantity_changed' => $now]);
                }
            }

            $user->update([
                'energy' => $user->energy,
                'last_energy_changed' => $now,
                'vacation_started_at' => $now,
                'vacation_until' => $now->copy()->addDays($days),
                'vacation_reminded_at' => null,
            ]);
        });
    }

    /**
     * Get the time from which the player can come back.
     *
     * @return Carbon
     */
    public function returnsAt(User $user)
    {
        return $user->vacation_started_at->copy()
            ->addDays((int) config('game.vacation.min_days'))
            ->min($user->vacation_until);
    }

    /**
     * End the vacation before its time.
     *
     * @return bool
     */
    public function stop(User $user)
    {
        return DB::transaction(function () use ($user) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();

            if (! $user->isOnVacation() || $this->returnsAt($user)->isFuture()) {
                return false;
            }

            return $user->update(['vacation_until' => Carbon::now()]);
        });
    }

    /**
     * Remind the players of the end, because then the protection is over.
     *
     * @return int
     */
    public function run()
    {
        $users = User::whereNull('vacation_reminded_at')
            ->whereBetween('vacation_until', [Carbon::now(), Carbon::now()->addHours(static::REMIND_HOURS)])
            ->get();

        foreach ($users as $user) {
            $user->update(['vacation_reminded_at' => Carbon::now()]);

            $message = Message::create([
                'recipient_id' => $user->id,
                'message' => trans('messages.vacation.reminder', ['datetime' => $this->format($user->vacation_until)]),
            ]);

            $user->notify(new MessageSended($message->id, false));
        }

        return $users->count();
    }

    /**
     * Format the time in the time zone of the game.
     *
     * @return string
     */
    public function format(Carbon $time)
    {
        return $time->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i');
    }
}
