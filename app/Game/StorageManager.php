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
     * Take the resources with a pivot quantity, first from the mothership and then from the capital.
     */
    public function takeResources(User $user, Collection $resources)
    {
        $capital = $user->capital()->first();
        $storage = $user->resources()->get()->keyBy('id');

        foreach ($resources as $resource) {
            $rest = $this->takeStorage($storage->get($resource->id), $resource->pivot->quantity);

            if ($rest > 0) {
                $capital->findStockByResource($resource)->decrementQuantity($rest);
            }
        }
    }

    /**
     * Take the units with a pivot quantity, first from the mothership and then from the capital.
     */
    public function takeUnits(User $user, Collection $units)
    {
        $capital = $user->capital()->first();
        $storage = $user->units()->get()->keyBy('id');

        foreach ($units as $unit) {
            $rest = $this->takeStorage($storage->get($unit->id), $unit->pivot->quantity);

            if ($rest > 0) {
                $capital->findPopulationByUnit($unit)->decrementQuantity($rest);
            }
        }
    }

    /**
     * Take the quantity from the mothership and get the missing rest.
     *
     * @return int
     */
    protected function takeStorage($item, $quantity)
    {
        $taken = $item ? min($item->pivot->quantity, $quantity) : 0;

        if ($taken > 0) {
            $item->pivot->update([
                'quantity' => $item->pivot->quantity - $taken,
            ]);
        }

        return $quantity - $taken;
    }
}
