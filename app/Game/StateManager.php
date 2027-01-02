<?php

namespace App\Game;

use App\Models\Building;
use App\Models\Megastructure;
use App\Models\Planet;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class StateManager
{
    /**
     * Synchronize the planet.
     */
    public function syncPlanet(Planet $planet)
    {
        /** @var \App\Models\Stock $stock */
        $stock = $planet->stocks()->firstOrNew([
            'resource_id' => $planet->resource_id,
        ]);

        $stock->setRelation('planet', $planet)->fill([
            'quantity' => max(0, $stock->quantity),
            'last_quantity_changed' => Carbon::now(),
        ])->save();

        $attributes = (new Collection($planet->attributesToArray()))->only([
            'capacity', 'supply', 'mining_rate', 'production_rate', 'defense_bonus', 'construction_time_bonus',
        ])->transform(function () {
            return null;
        });

        // The central comes first, the others add something to it.
        $buildings = $planet->findBuildings()->sortBy('type');

        $buildings->each(function (Building $building) use ($attributes) {
            $attributes->transform(function ($value, $key) use ($building) {
                // The workshop only makes the time shorter which the central leaves.
                return $key === 'construction_time_bonus' && $building->type == Building::TYPE_SUPPORT
                    ? 1 - (1 - $value) * (1 - $building->{$key})
                    : $value + $building->{$key};
            });
        });

        $refinery = $buildings->sum('mining_bonus');

        if ($refinery && $attributes->get('mining_rate')) {
            $attributes['mining_rate'] = (int) round($attributes['mining_rate'] * (1 + $refinery));
        }

        $attributes = $this->applyTechnologies($planet, $attributes->toArray());
        $dyson = app(MegastructureManager::class)->bonus($planet->user, Megastructure::DYSON);

        if (! empty($attributes['production_rate']) && $dyson) {
            $attributes['production_rate'] = (int) round($attributes['production_rate'] * (1 + $dyson));
        }

        $attributes = app(FocusManager::class)->apply(
            $planet, app(MoonManager::class)->apply($planet, $attributes)
        );

        $planet->update(
            app(InvasionManager::class)->apply($planet, app(TerritoryManager::class)->apply(
                $planet, app(DiscoveryManager::class)->apply($planet, $attributes)
            ))
        );
    }

    /**
     * Synchronize every occupied planet and every player, for example after the
     * buildings or the speed of the game are changed.
     */
    public function syncAll()
    {
        Planet::whereNotNull('user_id')->with('user')->chunkById(200, function ($planets) {
            $planets->each(function (Planet $planet) {
                $this->syncPlanet($planet);
            });
        });

        User::whereNotNull('started_at')->chunkById(200, function ($users) {
            $users->each(function (User $user) {
                $this->syncUser($user);
            });
        });
    }

    /**
     * Add the technologies of the owner.
     *
     * @return array
     */
    protected function applyTechnologies(Planet $planet, array $attributes)
    {
        $values = app(TechnologyManager::class)->values($planet->user);

        $technologies = [
            'mining_rate' => TechnologyManager::MINING,
            'production_rate' => TechnologyManager::ENERGY,
            'capacity' => TechnologyManager::STORAGE,
            'supply' => TechnologyManager::HANGAR,
        ];

        foreach ($technologies as $name => $type) {
            if (! empty($attributes[$name]) && $values[$type]) {
                $attributes[$name] = (int) round($attributes[$name] * (1 + $values[$type] / 100));
            }
        }

        if (array_key_exists('defense_bonus', $attributes) && $values[TechnologyManager::FORTRESS]) {
            $attributes['defense_bonus'] = (1 + $attributes['defense_bonus']) * (1 + $values[TechnologyManager::FORTRESS] / 100) - 1;
        }

        if (array_key_exists('construction_time_bonus', $attributes) && $values[TechnologyManager::CONSTRUCTION]) {
            $attributes['construction_time_bonus'] = 1
                - max(0, 1 - $attributes['construction_time_bonus']) * (1 - $values[TechnologyManager::CONSTRUCTION] / 100);
        }

        return $attributes;
    }

    /**
     * Synchronize the user.
     */
    public function syncUser(User $user)
    {
        $productionRate = (int) $user->planets()->sum('production_rate');

        $user->update([
            'energy' => $user->energy,
            'penalty_rate' => $user->calculatePenaltyRate(),
            'production_rate' => $productionRate,
            'last_energy_changed' => Carbon::now(),
        ] + app(FairnessManager::class)->fleet($user, $productionRate));
    }
}
