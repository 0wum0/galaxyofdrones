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
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Several players attack a planet together. The fleets start on their own
 * planets, arrive at the same time and fight as one fleet. The first attack
 * leads the group.
 */
class GroupManager
{
    /**
     * The part of the attack power which makes a partner a winner too.
     */
    const WINNER_SHARE = .1;

    public function __construct(
        protected FleetManager $fleetManager,
        protected FairnessManager $fairnessManager,
        protected StorageManager $storageManager
    ) {
    }

    /**
     * May the user join the attack?
     *
     * @return array|null the action and the reason, null if it is not an attack which others can join
     */
    public function action(User $user, Movement $attack)
    {
        if ($attack->type != Movement::TYPE_ATTACK || ! config('game.group.is_enabled')) {
            return null;
        }

        $reason = $this->blockReason($user, $attack->end);

        return $reason ? [null, $reason] : ['join', null];
    }

    /**
     * The same rules as for an own attack.
     *
     * @return string|null
     */
    protected function blockReason(User $user, Planet $planet)
    {
        if ($this->fleetManager->isFriend($user, $planet->user)) {
            return 'friend';
        }

        if (! $planet->user_id && $planet->enemy && ! $planet->enemy->isAttackableBy($user)) {
            return 'enemy';
        }

        return $this->fairnessManager->blockReason($user, $planet->user, $planet);
    }

    /**
     * Get the seconds the attack can still wait for a slower fleet.
     *
     * @return int
     */
    public function wait(Movement $attack)
    {
        return $attack->remaining < 2 ? 0 : max(0, (int) config('game.group.wait') - $attack->waited);
    }

    /**
     * Get the seconds a ship needs from the planet, null if it is too slow.
     *
     * @return int|null
     */
    public function seconds(Movement $attack, Planet $planet, $speed)
    {
        $seconds = max(1, (int) round($attack->end->travelTimeTo($planet) / max(0.01, $speed)));

        return $attack->remaining >= 2 && $seconds <= $attack->remaining + $this->wait($attack) ? $seconds : null;
    }

    /**
     * Join an attack. The ships are already checked.
     *
     * @return Movement
     */
    public function join(User $user, Movement $attack, Planet $planet, Collection $units, Collection $quantities)
    {
        $partners = $this->partners($attack);

        if ($partners->count() >= config('game.group.limit')) {
            $this->fail('group_full');
        }

        $seconds = $this->seconds($attack, $planet, $units->min('speed')) ?: $this->fail('too_late');
        $endedAt = Carbon::now()->addSeconds($seconds);
        $delay = max(0, (int) $attack->ended_at->diffInSeconds($endedAt, false));

        if ($delay) {
            $attack->update(['ended_at' => $endedAt, 'waited' => $attack->waited + $delay]);
            $partners->each->update(['ended_at' => $endedAt]);
        }

        // The end is the own planet, because the fleet comes back.
        $movement = Movement::create([
            'start_id' => $planet->id,
            'end_id' => $planet->id,
            'user_id' => $user->id,
            'type' => Movement::TYPE_JOIN,
            'target_id' => $attack->id,
            'end_x' => $attack->end->x,
            'end_y' => $attack->end->y,
            'ended_at' => $attack->ended_at,
        ]);

        foreach ($units as $unit) {
            $this->storageManager->decrementPopulation($planet, $unit, $quantities->get($unit->id));
            $movement->units()->attach($unit->id, ['quantity' => $quantities->get($unit->id)]);
        }

        $this->fairnessManager->attack($user, $attack->end->user);
        app(MovementManager::class)->launch($movement);

        if ($attack->user_id != $user->id) {
            $this->tell($attack->user, trans('messages.group.message_joined', [
                'user' => $user->username, 'planet' => $attack->end->display_name, 'count' => $quantities->sum(),
            ]));
        }

        foreach ($partners->pluck('user_id')->push($attack->user_id, $attack->end->user_id)->filter()->unique() as $id) {
            event(new UserUpdated($id));
        }

        return $movement;
    }

    /**
     * Get the fleets which attack together with this one.
     *
     * @return Collection
     */
    public function partners(Movement $attack)
    {
        return Movement::with('user', 'units', 'end')
            ->where('type', Movement::TYPE_JOIN)
            ->where('target_id', $attack->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Get the fleets which can fight. The others turn around, because the
     * owner has become a friend or the planet a protected one.
     *
     * @return Collection
     */
    public function fighters(Movement $attack)
    {
        [$fighters, $others] = $this->partners($attack)->partition(
            fn (Movement $fleet) => ! $this->blockReason($fleet->user, $attack->end)
        );

        $this->sendHome($others);

        return $fighters->values();
    }

    /**
     * A fleet of a group has arrived. If the attack is still there, all of them fight.
     */
    public function arrive(Movement $movement)
    {
        $attack = Movement::whereKey($movement->target_id)->where('type', Movement::TYPE_ATTACK)->lockForUpdate()->first();

        if ($attack) {
            app(MovementManager::class)->finish($attack);
        }

        // Somebody has stopped the attack on its way.
        if (Movement::whereKey($movement->id)->exists()) {
            $this->sendHome(collect([$movement]));
        }
    }

    /**
     * Get the players who have really helped to win, one ship is not enough.
     *
     * @return Collection
     */
    public function winners(Movement $attack, Collection $partners)
    {
        $strengths = collect([$attack])->concat($partners)->groupBy('user_id')
            ->map(fn (Collection $fleets) => $fleets->sum(fn (Movement $fleet) => $this->fleetManager->strength($fleet, 'attack')));

        return $partners->pluck('user', 'user_id')
            ->filter(fn (User $user, $id) => $strengths[$id] >= $strengths->sum() * static::WINNER_SHARE)
            ->put($attack->user_id, $attack->user);
    }

    /**
     * Send the group home after the battle and divide the loot by the free
     * capacity. The losses are already in the units.
     *
     * @return Collection the part of the leader
     */
    public function divide(Movement $attack, Collection $partners, BattleLog $battleLog)
    {
        $loot = $battleLog->resources()->get();

        if ($partners->isEmpty()) {
            return $loot;
        }

        $capacities = collect([$attack])->concat($partners)->mapWithKeys(fn (Movement $fleet) => [
            $fleet->id => $fleet->units->sum(fn (Unit $unit) => $unit->capacity * ($unit->pivot->quantity - $unit->pivot->losses)),
        ]);
        $isWon = $battleLog->winner == BattleLog::WINNER_ATTACKER;

        foreach ($partners as $fleet) {
            $share = $capacities->sum() ? $capacities[$fleet->id] / $capacities->sum() : 0;
            $resources = [];

            foreach ($loot as $resource) {
                $resources[$resource->id] = (int) floor($resource->pivot->losses * $share);
            }

            $resources = array_filter($resources);
            $losses = $fleet->units->mapWithKeys(fn (Unit $unit) => [$unit->id => (int) $unit->pivot->losses]);

            $this->tell($fleet->user, trans('messages.group.message_'.($isWon ? 'won' : 'lost'), [
                'user' => $attack->user->username,
                'planet' => $battleLog->end_name,
                'losses' => $losses->sum(),
                'total' => $fleet->units->sum('pivot.quantity'),
                'loot' => array_sum($resources),
            ]));

            $this->fleetManager->applyLosses($fleet, $losses);
            $this->sendHome(collect([$fleet]), $resources);
            $capacities[$fleet->id] = $resources;
        }

        return $loot->each(function ($resource) use ($capacities, $partners) {
            $resource->pivot->losses -= $partners->sum(fn (Movement $fleet) => $capacities[$fleet->id][$resource->id] ?? 0);
        });
    }

    /**
     * Turn around with the ships which are left.
     */
    public function sendHome(Collection $fleets, array $resources = [])
    {
        foreach ($fleets as $fleet) {
            // The own planet could be lost in the meantime.
            if ($fleet->end->user_id != $fleet->user_id && $fleet->user->capital_id) {
                $fleet->fill(['start_id' => $fleet->user->capital_id, 'end_id' => $fleet->user->capital_id])
                    ->unsetRelation('start')
                    ->unsetRelation('end');
            }

            $this->fleetManager->sendHome($fleet, $resources);
            $fleet->delete();
            event(new UserUpdated($fleet->user_id));
        }
    }

    protected function tell(User $user, $text)
    {
        if ($user->is_bot) {
            return;
        }

        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        $user->notify(new MessageSended($message->id, false));
    }

    protected function fail($error)
    {
        throw ValidationException::withMessages(['fleet' => trans("messages.fleet.{$error}")]);
    }
}
