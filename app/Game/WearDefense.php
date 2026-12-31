<?php

namespace App\Game;

use App\Models\Movement;
use App\Models\Planet;
use App\Models\Rescue;
use App\Models\Resource;
use App\Models\Stock;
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

    /**
     * After that the ships have found a new home.
     */
    const RESCUE_DAYS = 7;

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

            $refuge = $user->planets()->findOrFail($target['id']);
            $ships = $this->fitting($user, $refuge, $ships);
            $quantities = $ships->pluck('available', 'id')->toBase();
            $cargo = $this->cargo($user, $planet, $refuge, $ships);
            $fleet = $this->fly($user, $planet, $refuge, $quantities, $cargo);

            Rescue::create([
                'user_id' => $user->id,
                'movement_id' => $fleet->id,
                'home_id' => $planet->id,
                'refuge_id' => $refuge->id,
                'units' => $quantities->all(),
                'resources' => $cargo->all(),
            ]);
        });
    }

    /**
     * Get the saved ships which can go home, because nobody attacks it anymore.
     *
     * @return array
     */
    public function rescues(User $user)
    {
        $attacked = $this->attacked($user);

        return Rescue::with('home', 'refuge', 'movement')
            ->where('user_id', $user->id)
            ->where('created_at', '>', Carbon::now()->subDays(static::RESCUE_DAYS))
            ->latest('id')
            ->get()
            ->filter(fn (Rescue $rescue) => $rescue->home?->user_id == $user->id
                && $rescue->refuge?->user_id == $user->id && ! $attacked->contains($rescue->home_id))
            ->map(function (Rescue $rescue) use ($user) {
                $fleet = $this->fleetOf($rescue);

                if ($fleet && $fleet->remaining < 2) {
                    return;
                }

                $ships = $fleet ? collect() : $this->returning($user, $rescue);
                $quantity = $fleet ? $fleet->units->sum('pivot.quantity') : $ships->sum('available');

                return $quantity ? [
                    'id' => $rescue->id,
                    'from' => $rescue->refuge->display_name,
                    'to' => $rescue->home->display_name,
                    'ships' => (int) $quantity,
                    'is_flying' => (bool) $fleet,
                    'seconds' => $fleet
                        ? max(1, (int) $fleet->created_at->diffInSeconds(Carbon::now(), true))
                        : $this->flightTime($rescue->refuge, $rescue->home, $ships),
                ] : null;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Bring the saved ships home. A fleet which still flies turns around.
     */
    public function comeBack(User $user, $rescueId)
    {
        DB::transaction(function () use ($user, $rescueId) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $rescue = Rescue::where('user_id', $user->id)->find($rescueId);

            if (! $rescue || $rescue->home?->user_id != $user->id || $rescue->refuge?->user_id != $user->id) {
                $this->fail('no_rescue');
            }

            if ($this->attacked($user)->contains($rescue->home_id)) {
                $this->fail('still_attacked');
            }

            $fleet = Movement::whereKey($rescue->movement_id)->lockForUpdate()->first();

            if ($fleet) {
                $this->turnAround($user, $fleet);
            } else {
                $ships = $this->returning($user, $rescue);

                if ($ships->isEmpty()) {
                    $this->fail('no_rescue');
                }

                $this->fly(
                    $user, $rescue->refuge, $rescue->home, $ships->pluck('available', 'id')->toBase(),
                    $this->cargo($user, $rescue->refuge, $rescue->home, $ships, $rescue->resources)
                );
            }

            $rescue->delete();
        });
    }

    /**
     * The way back takes as long as the fleet has been flying.
     */
    protected function turnAround(User $user, Movement $fleet)
    {
        if ($fleet->remaining < 2) {
            $this->fail('landing');
        }

        // Somebody who already hunts the fleet has calculated the old way.
        if ($this->fleetManager->followers($fleet, Movement::TYPE_INTERCEPT)->isNotEmpty()) {
            $this->fail('hunted');
        }

        // New ships could have taken the places at home.
        if ($fleet->start_id != $user->capital_id && $this->room($user, $fleet->start) < $this->supply($fleet)) {
            $this->fail('no_room');
        }

        $now = Carbon::now();
        $elapsed = max(1, (int) $fleet->created_at->diffInSeconds($now, true));
        $passage = $fleet->passage() ?: [null, null, null, null];

        // As if it had started at the other end, so it stays where it is on the starmap.
        $fleet->forceFill([
            'start_id' => $fleet->end_id,
            'end_id' => $fleet->start_id,
            'via_x' => $passage[2],
            'via_y' => $passage[3],
            'out_x' => $passage[0],
            'out_y' => $passage[1],
            'created_at' => $now->copy()->subSeconds($fleet->remaining),
            'ended_at' => $now->copy()->addSeconds($elapsed),
        ])->save();

        $this->movementManager->launch($fleet->fresh());
    }

    /**
     * Send ships and their cargo from one own planet to another one.
     *
     * @return Movement
     */
    protected function fly(User $user, Planet $from, Planet $to, Collection $quantities, Collection $cargo)
    {
        // The manager takes the ships from the current planet of the player.
        $from->setRelation('user', $user);
        $guard = $this->auth->guard();
        $before = $guard->user();

        try {
            $guard->setUser($user->setRelation('current', $from));
            $movement = $this->movementManager->createSupport($to, Unit::findAllByIds($quantities->keys()), $quantities);

            foreach (Resource::findAllByIds($cargo->keys()) as $resource) {
                $this->storageManager->decrementStock($from, $resource, $cargo->get($resource->id));
                $movement->resources()->attach($resource->id, ['quantity' => $cargo->get($resource->id)]);
            }

            return $movement;
        } finally {
            $guard->setUser($before);
        }
    }

    /**
     * Load the most valuable resources, as much as the freighters carry and the other storage takes.
     *
     * @param array|null $limits only these resources, keyed by the id
     *
     * @return Collection the quantities, keyed by the resource id
     */
    protected function cargo(User $user, Planet $from, Planet $to, Collection $ships, ?array $limits = null)
    {
        $room = (int) $ships->where('type', Unit::TYPE_TRANSPORTER)->sum(fn (Unit $unit) => $unit->available * $unit->capacity);

        // The storage of the mothership has no limit.
        if ($to->id != $user->capital_id) {
            $room = min($room, max(0, (int) $to->free_capacity));
        }

        $stored = $limits !== null && $from->id == $user->capital_id
            ? $user->resources()->get()->pluck('pivot.quantity', 'id')
            : collect();
        $quantities = $from->stocks()->get()
            ->mapWithKeys(fn (Stock $stock) => [$stock->resource_id => (int) $stock->setRelation('planet', $from)->quantity]);

        foreach ($stored as $id => $quantity) {
            $quantities[$id] = $quantities->get($id, 0) + (int) $quantity;
        }

        $cargo = collect();

        foreach (Resource::whereKey($quantities->keys())->orderByDesc('efficiency')->orderBy('id')->get() as $resource) {
            $quantity = min($room, $quantities->get($resource->id), $limits === null ? PHP_INT_MAX : (int) ($limits[$resource->id] ?? 0));

            if ($quantity > 0) {
                $cargo[$resource->id] = $quantity;
                $room -= $quantity;
            }
        }

        return $cargo;
    }

    /**
     * Get the ships which find a place, the most expensive ones first. Without supply they would be lost.
     */
    protected function fitting(User $user, Planet $target, Collection $ships)
    {
        // The hangar of the mothership has no limit.
        if ($target->id == $user->capital_id) {
            return $ships;
        }

        $room = $this->room($user, $target);

        return $ships->sortByDesc('train_cost')
            ->map(function (Unit $unit) use (&$room) {
                $unit = clone $unit;
                $unit->available = $unit->supply > 0 ? min($unit->available, max(0, (int) floor($room / $unit->supply))) : $unit->available;
                $room -= $unit->available * $unit->supply;

                return $unit;
            })
            ->filter(fn (Unit $unit) => $unit->available > 0)
            ->values();
    }

    /**
     * Get the free supply without the ships which are already on the way.
     */
    protected function room(User $user, Planet $target)
    {
        return $target->free_supply - Movement::with('units')
            ->where('user_id', $user->id)
            ->where('end_id', $target->id)
            ->where('type', Movement::TYPE_SUPPORT)
            ->get()
            ->sum(fn (Movement $fleet) => $this->supply($fleet));
    }

    protected function supply(Movement $fleet)
    {
        return $fleet->units->sum(fn (Unit $unit) => $unit->pivot->quantity * $unit->supply);
    }

    /**
     * Get the ships of the rescue which are still on the other planet and find a place at home.
     */
    protected function returning(User $user, Rescue $rescue)
    {
        $ships = $this->ships($user, $rescue->refuge)
            ->each(fn (Unit $unit) => $unit->available = min($unit->available, (int) ($rescue->units[$unit->id] ?? 0)))
            ->filter(fn (Unit $unit) => $unit->available > 0)
            ->values();

        return $this->fitting($user, $rescue->home, $ships);
    }

    protected function fleetOf(Rescue $rescue)
    {
        return $rescue->movement?->loadMissing('units');
    }

    protected function flightTime(Planet $from, Planet $to, Collection $ships)
    {
        return (int) round($to->travelTimeTo($from) / max(0.01, (float) $ships->min('speed')));
    }

    /**
     * Get the ids of the planets with an attack.
     */
    protected function attacked(User $user)
    {
        return Movement::whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])
            ->where('user_id', '!=', $user->id)
            ->where('ended_at', '>', Carbon::now())
            ->whereIn('end_id', $user->planets()->pluck('id'))
            ->pluck('end_id');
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
     * Get the own planets without an attack, the one with the most room first and then the nearest one.
     */
    protected function targets(User $user, Planet $planet, Collection $ships)
    {
        return $user->planets()->whereKeyNot($planet->id)->whereNotIn('id', $this->attacked($user))->get()
            ->map(function (Planet $target) use ($user, $planet, $ships) {
                $fitting = $this->fitting($user, $target, $ships);

                return $fitting->isEmpty() ? null : [
                    'id' => $target->id,
                    'name' => $target->display_name,
                    'resource_id' => $target->resource_id,
                    'seconds' => $this->flightTime($planet, $target, $fitting),
                    // Where not everybody finds a place, the others stay at home.
                    'ships' => (int) $fitting->sum('available'),
                    // What the freighters take along.
                    'resources' => (int) $this->cargo($user, $planet, $target, $fitting)->sum(),
                ];
            })
            ->filter()
            ->sortBy([['ships', 'desc'], ['seconds', 'asc']])
            ->values();
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['fleet' => trans("messages.wear.{$message}")]);
    }
}
