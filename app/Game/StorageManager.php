<?php

namespace App\Game;

use App\Models\Planet;
use App\Models\Resource;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Collection;

class StorageManager
{
    /**
     * Has stock?
     *
     * @param int  $quantity
     * @param bool $withoutStorage
     *
     * @return bool
     */
    public function hasStock(Planet $planet, Resource $resource, $quantity, $withoutStorage = false)
    {
        $stock = $planet->findStockByResource($resource);

        if ($withoutStorage || ! $planet->isCapital()) {
            return $stock && $stock->hasQuantity($quantity);
        }

        $userResource = $planet->user->resources->firstWhere('id', $resource->id);

        if (! $stock && ! $userResource) {
            return false;
        }

        if ($stock && ! $userResource) {
            return $stock && $stock->hasQuantity($quantity);
        }

        if (! $stock && $userResource) {
            return $quantity <= $userResource->pivot->quantity;
        }

        if ($stock) {
            $quantity -= $stock->quantity;
        }

        if ($quantity > $userResource->pivot->quantity) {
            return false;
        }

        return true;
    }

    /**
     * Decrement the stock.
     *
     * @param int  $quantity
     * @param bool $withoutStorage
     */
    public function decrementStock(Planet $planet, Resource $resource, $quantity, $withoutStorage = false)
    {
        $stock = $planet->findStockByResource($resource);

        if ($withoutStorage || ! $planet->isCapital()) {
            $stock->decrementQuantity($quantity);
        } else {
            $userResource = $planet->user->resources->firstWhere('id', $resource->id);

            if ($stock && ! $userResource) {
                $stock->decrementQuantity($quantity);
            } elseif (! $stock && $userResource) {
                $userResource->pivot->update([
                    'quantity' => max(0, $userResource->pivot->quantity - $quantity),
                ]);
            } else {
                if ($stock->hasQuantity($quantity)) {
                    $stock->decrementQuantity($quantity);
                } else {
                    $storageQuantity = $quantity - $stock->quantity;

                    $userResource->pivot->update([
                        'quantity' => max(0, $userResource->pivot->quantity - $storageQuantity),
                    ]);

                    $stock->decrementQuantity(
                        $quantity - $storageQuantity
                    );
                }
            }
        }
    }

    /**
     * Has population?
     *
     * @param int  $quantity
     * @param bool $withoutStorage
     *
     * @return bool
     */
    public function hasPopulation(Planet $planet, Unit $unit, $quantity, $withoutStorage = false)
    {
        $population = $planet->findPopulationByUnit($unit);

        if ($withoutStorage || ! $planet->isCapital()) {
            return $population && $population->hasQuantity($quantity);
        }

        $userUnit = $planet->user->units->firstWhere('id', $unit->id);

        if (! $population && ! $userUnit) {
            return false;
        }

        if ($population && ! $userUnit) {
            return $population && $population->hasQuantity($quantity);
        }

        if (! $population && $userUnit) {
            return $quantity <= $userUnit->pivot->quantity;
        }

        if ($population) {
            $quantity -= $population->quantity;
        }

        if ($quantity > $userUnit->pivot->quantity) {
            return false;
        }

        return true;
    }

    /**
     * Decrement the population.
     *
     * @param int  $quantity
     * @param bool $withoutStorage
     */
    public function decrementPopulation(Planet $planet, Unit $unit, $quantity, $withoutStorage = false)
    {
        $population = $planet->findPopulationByUnit($unit);

        if ($withoutStorage || ! $planet->isCapital()) {
            $population->decrementQuantity($quantity);
        } else {
            $userUnit = $planet->user->units->firstWhere('id', $unit->id);

            if ($population && ! $userUnit) {
                $population->decrementQuantity($quantity);
            } elseif (! $population && $userUnit) {
                $userUnit->pivot->update([
                    'quantity' => max(0, $userUnit->pivot->quantity - $quantity),
                ]);
            } else {
                if ($population->hasQuantity($quantity)) {
                    $population->decrementQuantity($quantity);
                } else {
                    $storageQuantity = $quantity - $population->quantity;

                    $userUnit->pivot->update([
                        'quantity' => max(0, $userUnit->pivot->quantity - $storageQuantity),
                    ]);

                    $population->decrementQuantity(
                        $quantity - $storageQuantity
                    );
                }
            }
        }
    }

    /**
     * Get the resource quantities on the mothership and the capital, keyed by the resource id.
     *
     * The mothership orbits the capital, so both storages count for a mission.
     *
     * @return array{storage: \Illuminate\Support\Collection, planet: \Illuminate\Support\Collection}
     */
    public function resourceQuantities(User $user)
    {
        $capital = $user->capital()->first();

        return [
            'storage' => $user->resources()->get()->pluck('pivot.quantity', 'id'),
            'planet' => $capital
                ? $capital->stocks()->get()->mapWithKeys(fn (Stock $stock) => [
                    $stock->resource_id => (int) $stock->setRelation('planet', $capital)->quantity,
                ])
                : collect(),
        ];
    }

    /**
     * Get the unit quantities on the mothership and the capital, keyed by the unit id.
     *
     * @return array{storage: \Illuminate\Support\Collection, planet: \Illuminate\Support\Collection}
     */
    public function unitQuantities(User $user)
    {
        $capital = $user->capital()->first();

        return [
            'storage' => $user->units()->get()->pluck('pivot.quantity', 'id'),
            'planet' => $capital
                ? $capital->populations()->pluck('quantity', 'unit_id')
                : collect(),
        ];
    }

    /**
     * Do the mothership and the capital hold all of the items with a pivot quantity?
     *
     * @return bool
     */
    public function covers(array $quantities, Collection $items)
    {
        return $items->every(
            fn ($item) => $quantities['storage']->get($item->id, 0) + $quantities['planet']->get($item->id, 0) >= $item->pivot->quantity
        );
    }

    /**
     * Get the quantity on the mothership and the capital.
     *
     * @param \App\Models\Resource|Unit $item
     *
     * @return int
     */
    public function available(User $user, $item)
    {
        $quantities = $item instanceof Unit
            ? $this->unitQuantities($user)
            : $this->resourceQuantities($user);

        return (int) ($quantities['storage']->get($item->id, 0) + $quantities['planet']->get($item->id, 0));
    }

    /**
     * Take the items with a pivot quantity.
     */
    public function takeAll(User $user, Collection $items)
    {
        foreach ($items as $item) {
            $this->take($user, $item, $item->pivot->quantity);
        }
    }

    /**
     * Take the quantity, first from the mothership and then from the capital.
     *
     * @param \App\Models\Resource|Unit $item
     */
    public function take(User $user, $item, $quantity)
    {
        $stored = $this->stored($user, $item);
        $taken = $stored ? min($stored->pivot->quantity, $quantity) : 0;

        if ($taken > 0) {
            $stored->pivot->update([
                'quantity' => $stored->pivot->quantity - $taken,
            ]);
        }

        if ($quantity > $taken) {
            $capital = $user->capital()->first();

            $item = $item instanceof Unit
                ? $capital->findPopulationByUnit($item)
                : $capital->findStockByResource($item);

            $item->decrementQuantity($quantity - $taken);
        }
    }

    /**
     * Put the quantity on the mothership.
     *
     * @param \App\Models\Resource|Unit $item
     */
    public function give(User $user, $item, $quantity)
    {
        $stored = $this->stored($user, $item);

        if ($stored) {
            $stored->pivot->update([
                'quantity' => $stored->pivot->quantity + $quantity,
            ]);

            return;
        }

        $relation = $item instanceof Unit ? $user->units() : $user->resources();

        $relation->attach($item->id, [
            'is_researched' => false,
            'quantity' => $quantity,
        ]);
    }

    /**
     * Get the item with the pivot of the mothership.
     */
    protected function stored(User $user, $item)
    {
        return $item instanceof Unit
            ? $user->units()->where('unit_id', $item->id)->first()
            : $user->resources()->where('resource_id', $item->id)->first();
    }

    /**
     * Get the units of the types on the planet. The hangar of the mothership counts for the capital.
     *
     * @return \Illuminate\Database\Eloquent\Collection the units with their "available" quantity
     */
    public function hangar(Planet $planet, User $user, array $types)
    {
        $quantities = $planet->populations->pluck('quantity', 'unit_id');

        if ($planet->id == $user->capital_id) {
            foreach ($user->units as $unit) {
                $quantities[$unit->id] = $quantities->get($unit->id, 0) + $unit->pivot->quantity;
            }
        }

        $units = Unit::whereIn('type', $types)->whereKey($quantities->filter()->keys())->orderBy('sort_order')->get();
        app(TechnologyManager::class)->tune($user, $units);

        return $units->each(fn (Unit $unit) => $unit->available = $quantities->get($unit->id));
    }
}
