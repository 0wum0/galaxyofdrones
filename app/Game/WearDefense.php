<?php

namespace App\Game;

use App\Models\Movement;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;
use App\Support\Universe;
use App\Transformers\FleetTransformer;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * One tap on the watch against an attack: catch the fleet, or bring the own
 * ships to safety. The rules and the prices are the same as in the game.
 */
class WearDefense
{
    const OUTLOOK_GOOD = 'good';
    const OUTLOOK_CLOSE = 'close';
    const OUTLOOK_BAD = 'bad';

    /**
     * More ships than this are not needed, they can protect something else.
     */
    const ENOUGH = 2;

    const GOOD = 1.5;
    const CLOSE = 0.8;

    const SHIPS = [
        Unit::TYPE_TRANSPORTER, Unit::TYPE_SCOUT, Unit::TYPE_FIGHTER,
        Unit::TYPE_HEAVY_FIGHTER, Unit::TYPE_SETTLER, Unit::TYPE_MINER,
    ];

    public function __construct(
        protected Auth $auth,
        protected FleetManager $fleetManager,
        protected StorageManager $storageManager,
        protected TechnologyManager $technologyManager,
        protected MovementManager $movementManager
    ) {
    }

    /**
     * What can the player do against the fleet?
     *
     * @return array
     */
    public function state(User $user, $movementId)
    {
        $movement = $this->threat($user, $movementId);
        $groups = $this->defenders($user, $movement);
        $isMine = $movement->end->user_id == $user->id;

        return [
            'id' => $movement->id,
            'defend' => $groups->isEmpty() ? null : [
                'ships' => $groups->sum(fn ($group) => $group['quantities']->sum()),
                'planets' => $groups->pluck('name'),
                'seconds' => $groups->max('seconds'),
                'outlook' => $this->outlook($user, $movement, $groups),
            ],
            // The own fleets which are already on their way.
            'flying' => $this->flying($user, $movement)->sum(fn (Movement $fleet) => $fleet->units->sum('pivot.quantity')),
            'save' => $isMine ? $this->saving($user, $movement->end) : null,
            'shield' => $isMine && ! Universe::isArtifact($movement->end) ? [
                'planet_id' => $movement->end_id,
                'price' => (int) config('game.shield.solarion_count'),
                'can_buy' => (bool) $user->hasSolarion(config('game.shield.solarion_count')),
            ] : null,
            'can_call' => $isMine && $movement->isAttack(),
        ];
    }

    /**
     * Send the needed ships against the fleet.
     */
    public function defend(User $user, $movementId)
    {
        DB::transaction(function () use ($user, $movementId) {
            // A second tap must see the ships which are already flying.
            User::whereKey($user->id)->lockForUpdate()->first();

            $movement = $this->threat($user, $movementId);
            $groups = $this->defenders($user, $movement);

            if ($groups->isEmpty()) {
                $this->fail($this->flying($user, $movement)->isEmpty() ? 'no_defenders' : 'enough');
            }

            foreach ($groups as $group) {
                $this->fleetManager->send($user->fresh(), $movement->id, $group['id'], $group['quantities']);
            }
        });
    }

    /**
     * Bring all ships from the attacked planet to another own planet.
     */
    public function save(User $user, $movementId, $targetId = null)
    {
        DB::transaction(function () use ($user, $movementId, $targetId) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $movement = $this->threat($user, $movementId);
            $planet = $movement->end;

            abort_unless($planet->user_id == $user->id, 403);

            $ships = $this->ships($user, $planet);
            $targets = $this->targets($user, $planet, $ships);
            $target = $targetId ? $targets->firstWhere('id', (int) $targetId) : $targets->first();

            if ($ships->isEmpty()) {
                $this->fail('no_ships');
            }

            if (! $target) {
                $this->fail('no_target');
            }

            // The manager takes the ships from the current planet of the player.
            $planet->setRelation('user', $user);
            $guard = $this->auth->guard();
            $before = $guard->user();

            try {
                $guard->setUser($user->setRelation('current', $planet));

                $this->movementManager->createSupport(
                    $user->planets()->findOrFail($target['id']),
                    Unit::findAllByIds($ships->pluck('id')),
                    $ships->pluck('available', 'id')->toBase()
                );
            } finally {
                $guard->setUser($before);
            }
        });
    }

    /**
     * @return Movement
     */
    protected function threat(User $user, $movementId)
    {
        $movement = $this->fleetManager->find($user, $movementId);

        if (! $movement || $movement->remaining < 2 || ! $movement->isHostile() || ! $this->fleetManager->isThreat($user, $movement)) {
            $this->fail('gone');
        }

        return $movement;
    }

    /**
     * Choose the ships which reach the fleet in time, from as few planets as possible.
     *
     * @return Collection
     */
    protected function defenders(User $user, Movement $movement)
    {
        if ($this->fleetManager->action($user, $movement)[0] !== 'defend') {
            return collect();
        }

        $needed = static::ENOUGH * $this->defense($movement);
        $attack = $this->flying($user, $movement)->sum(fn (Movement $fleet) => $this->fleetManager->strength($fleet, 'attack'));

        $groups = $this->fleetManager->hangars($user, $movement)
            ->map(function ($planet) {
                $units = collect($planet['units'])->whereNotNull('seconds')->where('quantity', '>', 0);

                return [
                    'id' => $planet['id'],
                    'name' => $planet['name'],
                    'seconds' => $units->max('seconds'),
                    'attack' => $units->sum(fn ($unit) => $unit['attack'] * $unit['quantity']),
                    'quantities' => $units->pluck('quantity', 'id'),
                ];
            })
            ->filter(fn ($group) => $group['attack'] > 0)
            ->sortByDesc('attack');

        $chosen = collect();

        foreach ($groups as $group) {
            if ($attack >= $needed) {
                break;
            }

            $attack += $group['attack'];
            $chosen->push($group);
        }

        return $chosen;
    }

    /**
     * Get the own fleets which are after the attackers.
     */
    protected function flying(User $user, Movement $movement)
    {
        return $this->fleetManager->followers($movement, Movement::TYPE_INTERCEPT)
            ->filter(fn (Movement $fleet) => $fleet->user_id == $user->id && $fleet->remaining > 0)
            ->values();
    }

    /**
     * The player does not know the number of the ships exactly, so the watch does not either.
     */
    protected function defense(Movement $movement)
    {
        $quantity = $movement->units->sum('pivot.quantity');

        return $quantity
            ? $this->fleetManager->strength($movement, 'defense') / $quantity * FleetTransformer::estimate($quantity)
            : 0;
    }

    protected function outlook(User $user, Movement $movement, Collection $groups)
    {
        $attack = $groups->sum('attack')
            + $this->flying($user, $movement)->sum(fn (Movement $fleet) => $this->fleetManager->strength($fleet, 'attack'));
        $defense = $this->defense($movement);

        return match (true) {
            $attack >= $defense * static::GOOD => static::OUTLOOK_GOOD,
            $attack >= $defense * static::CLOSE => static::OUTLOOK_CLOSE,
            default => static::OUTLOOK_BAD,
        };
    }

    protected function ships(User $user, Planet $planet)
    {
        $user->loadMissing('units');

        return $this->storageManager->hangar($planet->loadMissing('populations'), $user, static::SHIPS)
            ->filter(fn (Unit $unit) => $unit->available > 0 && $unit->speed > 0)
            ->values();
    }

    /**
     * @return array|null
     */
    protected function saving(User $user, Planet $planet)
    {
        $ships = $this->ships($user, $planet);

        return $ships->isEmpty() ? null : [
            'ships' => (int) $ships->sum('available'),
            'targets' => $this->targets($user, $planet, $ships)->take(5)->values(),
        ];
    }

    /**
     * Get the own planets without an attack, the nearest one first.
     */
    protected function targets(User $user, Planet $planet, Collection $ships)
    {
        $attacked = Movement::whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])
            ->where('user_id', '!=', $user->id)
            ->where('ended_at', '>', Carbon::now())
            ->pluck('end_id');
        $speed = max(0.01, (float) $ships->min('speed'));

        return $user->planets()->whereKeyNot($planet->id)->whereNotIn('id', $attacked)->get()
            ->map(fn (Planet $target) => [
                'id' => $target->id,
                'name' => $target->display_name,
                'resource_id' => $target->resource_id,
                'seconds' => (int) round($target->travelTimeTo($planet) / $speed),
            ])
            ->sortBy('seconds')
            ->values();
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['fleet' => trans("messages.wear.{$message}")]);
    }
}
