<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps the game fair: protection of the weaker players, bounties on the
 * superior ones and the upkeep of very big fleets.
 */
class FairnessManager
{
    /**
     * Without a login in this time a player is only protected as a newcomer.
     */
    const ACTIVE_DAYS = 14;

    /**
     * The days in which an attacked player may strike back.
     */
    const REVENGE_DAYS = 7;

    /**
     * A bounty is paid for this part of the destroyed value. Because it is less
     * than the loss, nobody can earn energy with a second account.
     */
    const BOUNTY_SHARE = 0.5;

    /**
     * The newspaper reports about payments from this amount.
     */
    const NEWS_BOUNTY = 1000;

    /**
     * A player has to pay at least this energy for a bounty.
     */
    const MIN_BOUNTY = 500;

    /**
     * Give a new player the protection.
     */
    public function start(User $user)
    {
        $days = (int) config('game.fairness.protection_days');

        $user->update(['protected_until' => $days ? Carbon::now()->addDays($days) : null]);
    }

    /**
     * Is it a protected newcomer?
     *
     * @return bool
     */
    public function isNewcomer(User $user)
    {
        return $user->protected_until
            && $user->protected_until->isFuture()
            && $user->level < config('game.fairness.protection_level');
    }

    /**
     * Get the reason why the player must not attack the other one. Nobody is
     * protected on the planet with the artifact.
     *
     * @return string|null
     */
    public function blockReason(User $attacker, ?User $defender, ?Planet $planet = null)
    {
        if (! $defender || $attacker->is($defender) || Universe::isArtifact($planet)) {
            return null;
        }

        if ($planet && app(CouncilManager::class)->isTruce($planet->x, $planet->y)) {
            return 'truce';
        }

        if ($defender->isOnVacation()) {
            return 'vacation';
        }

        if ($this->isNewcomer($defender)) {
            return 'newcomer';
        }

        return $this->isMuchWeaker($attacker, $defender) && ! app(WarManager::class)->isEnemy($attacker, $defender) ? 'weaker' : null;
    }

    /**
     * The bots are the training partners of the players, they can be attacked.
     *
     * @return bool
     */
    protected function isMuchWeaker(User $attacker, User $defender)
    {
        $ratio = (float) config('game.fairness.level_ratio');

        if ($ratio < 1 || $defender->isVisibleBot() || $attacker->level <= $defender->level * $ratio) {
            return false;
        }

        if ($defender->last_login && $defender->last_login < Carbon::now()->subDays(static::ACTIVE_DAYS)) {
            return false;
        }

        // Who attacks a stronger player has to live with the answer.
        return ! BattleLog::where('attacker_id', $defender->id)
            ->where('defender_id', $attacker->id)
            ->where('type', '!=', BattleLog::TYPE_SCOUT)
            ->where('created_at', '>=', Carbon::now()->subDays(static::REVENGE_DAYS))
            ->exists();
    }

    /**
     * Would this attack end the own protection?
     *
     * @return bool
     */
    public function endsProtection(User $attacker, ?User $defender)
    {
        return $defender && ! $defender->isVisibleBot() && $this->isNewcomer($attacker);
    }

    /**
     * End the protection of a newcomer who attacks others.
     */
    public function attack(User $attacker, ?User $defender)
    {
        if ($this->endsProtection($attacker, $defender)) {
            $attacker->update(['protected_until' => null]);

            event(new UserUpdated($attacker->id));
        }
    }

    /**
     * Get the size of all own units: on the planets, in the mothership and on
     * the way.
     *
     * @return int
     */
    public function fleetSupply(User $user)
    {
        $planets = DB::table('populations')
            ->join('planets', 'planets.id', '=', 'populations.planet_id')
            ->join('units', 'units.id', '=', 'populations.unit_id')
            ->where('planets.user_id', $user->id)
            ->sum(DB::raw(Universe::sql('populations.quantity * units.supply')));

        $mothership = DB::table('unit_user')
            ->join('units', 'units.id', '=', 'unit_user.unit_id')
            ->where('unit_user.user_id', $user->id)
            ->sum(DB::raw(Universe::sql('unit_user.quantity * units.supply')));

        $movements = DB::table('movement_unit')
            ->join('movements', 'movements.id', '=', 'movement_unit.movement_id')
            ->join('units', 'units.id', '=', 'movement_unit.unit_id')
            ->where('movements.user_id', $user->id)
            // The freighters of the market belong to the trade guild.
            ->where('movements.type', '!=', Movement::TYPE_DELIVERY)
            ->sum(DB::raw(Universe::sql('movement_unit.quantity * units.supply')));

        return (int) ($planets + $mothership + $movements);
    }

    /**
     * Get the energy per hour for a fleet. A part of the production is always
     * left.
     *
     * @return int
     */
    public function upkeep($supply, $productionRate)
    {
        if (! config('game.fairness.is_upkeep_enabled')) {
            return 0;
        }

        $upkeep = max(0, $supply - config('game.fairness.upkeep_free')) * config('game.fairness.upkeep_rate') * config('app.speed');

        return (int) round(min($upkeep, $productionRate * config('game.fairness.upkeep_max')));
    }

    /**
     * Get the values which are saved with the rates of the player.
     *
     * @return array
     */
    public function fleet(User $user, $productionRate)
    {
        $supply = $this->fleetSupply($user);

        return [
            'fleet_supply' => $supply,
            'upkeep_rate' => $this->upkeep($supply, $productionRate),
        ];
    }

    /**
     * Pay the bounty for the destroyed units.
     *
     * @return int
     */
    public function claim(BattleLog $battleLog)
    {
        if (! $battleLog->defender_id || ! $battleLog->defender?->bounty) {
            return 0;
        }

        return DB::transaction(function () use ($battleLog) {
            // Always in the same order, so two battles do not wait for each other.
            $users = User::whereKey([$battleLog->attacker_id, $battleLog->defender_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $hunter = $users->get($battleLog->attacker_id);
            $wanted = $users->get($battleLog->defender_id);

            $value = $battleLog->defenderUnits()->get()
                ->sum(fn (Unit $unit) => $unit->pivot->losses * $unit->getRawOriginal('train_cost'));

            $bounty = (int) min($wanted->bounty, floor($value * static::BOUNTY_SHARE));

            if ($bounty < 1) {
                return 0;
            }

            $wanted->update(['bounty' => $wanted->bounty - $bounty]);
            $hunter->incrementEnergy($bounty);

            $this->message($hunter, 'message_hunter', ['user' => $wanted->username, 'energy' => $bounty]);
            $this->message($wanted, 'message_wanted', ['user' => $hunter->username, 'energy' => $bounty]);

            if ($bounty >= static::NEWS_BOUNTY) {
                app(NewsManager::class)->write('bounty', 'news-bounty', [
                    'user' => $hunter->username,
                    'wanted' => $wanted->username,
                    'energy' => $bounty,
                ]);
            }

            event(new UserUpdated($hunter->id));
            event(new UserUpdated($wanted->id));

            return $bounty;
        });
    }

    /**
     * Place a bounty on another player. Nobody gets to know who has paid it.
     *
     * @throws ValidationException
     */
    public function place(User $user, User $target, int $energy)
    {
        DB::transaction(function () use ($user, $target, $energy) {
            $users = User::whereKey([$user->id, $target->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $user = $users->get($user->id);
            $target = $users->get($target->id);
            $max = max(0, config('game.contract.bounty_max') * $target->level - $target->bounty);

            if (! config('game.fairness.is_bounty_enabled') || $max < static::MIN_BOUNTY) {
                throw ValidationException::withMessages(['username' => trans('messages.contract.no_bounty')]);
            }

            if ($energy < static::MIN_BOUNTY || $energy > $max) {
                throw ValidationException::withMessages(['reward' => trans('messages.contract.reward_range', [
                    'min' => $this->number(static::MIN_BOUNTY),
                    'max' => $this->number($max),
                ])]);
            }

            if (! $user->hasEnergy($energy)) {
                throw ValidationException::withMessages(['reward' => trans('messages.market.no_energy')]);
            }

            $user->decrementEnergy($energy);
            $target->update(['bounty' => $target->bounty + $energy]);

            $this->message($target, 'message_placed', ['energy' => $energy]);

            if ($energy >= static::NEWS_BOUNTY) {
                app(NewsManager::class)->write('placed', 'news-wanted', ['user' => $target->username, 'energy' => $energy]);
            }
        });
    }

    /**
     * Get the players with a bounty.
     *
     * @return \Illuminate\Support\Collection
     */
    public function wanted()
    {
        return User::where('bounty', '>', 0)
            ->where('is_enabled', true)
            ->with('alliance')
            ->orderByDesc('bounty')
            ->orderBy('id')
            ->limit(20)
            ->get();
    }

    /**
     * Update the upkeep and the bounties.
     */
    public function run()
    {
        foreach (User::whereNotNull('started_at')->orderBy('id')->pluck('id') as $id) {
            DB::transaction(function () use ($id) {
                $user = User::whereKey($id)->lockForUpdate()->first();

                if (! $user) {
                    return;
                }

                $fleet = $this->fleet($user, $user->production_rate);
                $hasChanged = $fleet['upkeep_rate'] !== $user->upkeep_rate;

                // The energy until now has been produced with the old rate.
                $user->update($fleet + ($hasChanged ? [
                    'energy' => $user->energy,
                    'last_energy_changed' => Carbon::now(),
                ] : []));

                if ($hasChanged) {
                    event(new UserUpdated($user->id));
                }
            });
        }

        $this->raiseBounties();
    }

    /**
     * Once a day the bounty on the superior players grows.
     */
    protected function raiseBounties()
    {
        $daily = (int) config('game.fairness.bounty_daily');

        if (! config('game.fairness.is_bounty_enabled') || $daily < 1) {
            return;
        }

        $users = User::whereNotNull('started_at')
            ->where('is_enabled', true)
            ->where(function ($query) {
                $query->where('is_bot', true)->orWhere('last_login', '>=', Carbon::now()->subDays(static::ACTIVE_DAYS));
            })
            ->get();

        if ($users->count() < 2) {
            return;
        }

        $total = $users->sum('level');

        foreach ($users as $user) {
            $average = ($total - $user->level) / ($users->count() - 1);

            if ($user->isOnVacation() || $this->isNewcomer($user) || $user->level < config('game.fairness.bounty_level') || $user->level < $average * config('game.fairness.bounty_ratio')) {
                continue;
            }

            DB::transaction(function () use ($user, $daily) {
                $user = User::whereKey($user->id)->lockForUpdate()->first();
                $limit = $daily * $user->level * (int) config('game.fairness.bounty_days');

                if ($user->bounty >= $limit || ($user->bounty_raised_at && $user->bounty_raised_at > Carbon::now()->subDay())) {
                    return;
                }

                $isNew = ! $user->bounty;

                $user->update([
                    'bounty' => min($limit, $user->bounty + $daily * $user->level),
                    'bounty_raised_at' => Carbon::now(),
                ]);

                if ($isNew) {
                    $this->message($user, 'message_new', ['energy' => $user->bounty]);

                    app(NewsManager::class)->write('wanted', 'news-wanted', [
                        'user' => $user->username,
                        'level' => $user->level,
                        'energy' => $user->bounty,
                    ]);
                }

                event(new UserUpdated($user->id));
            });
        }
    }

    protected function number($value)
    {
        return number_format($value, 0, ',', app()->getLocale() === 'de' ? '.' : ',');
    }

    protected function message(User $user, $type, array $values)
    {
        if ($user->is_bot) {
            return;
        }

        $values['energy'] = $this->number($values['energy']);

        $message = Message::create([
            'recipient_id' => $user->id,
            'message' => trans("messages.fairness.{$type}", $values),
        ]);

        $user->notify(new MessageSended($message->id, false));
    }
}
