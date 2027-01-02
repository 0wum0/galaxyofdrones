<?php

namespace App\Transformers;

use App\Game\DecorManager;
use App\Game\EventManager;
use App\Game\FocusManager;
use App\Game\TechnologyManager;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;

class PlanetTransformer extends Transformer
{
    /**
     * {@inheritdoc}
     *
     * @param Planet $item
     */
    public function transform($item)
    {
        return [
            'id' => $item->id,
            'sync_version' => (int) $item->sync_version,
            'resource_id' => $item->resource_id,
            'user_id' => $item->user_id,
            'name' => $item->name,
            'display_name' => $item->display_name,
            'x' => $item->x,
            'y' => $item->y,
            'capacity' => $item->capacity,
            'supply' => $item->supply,
            'solarion' => $item->user->solarion,
            'mining_rate' => (int) round($item->mining_rate * app(EventManager::class)->factor(EventManager::MINING)),
            'production_rate' => (int) round($item->production_rate * app(EventManager::class)->factor(EventManager::ENERGY)),
            'incoming_movement' => $item->incomingMovementCount(),
            'incoming_attack_movement' => $item->incomingAttackMovementCount(),
            'outgoing_movement' => $item->outgoingMovementCount(),
            'outgoing_attack_movement' => $item->outgoingAttackMovementCount(),
            'construction' => $item->constructions()->count(),
            'upgrade' => $item->upgrades()->count(),
            'training' => $item->trainings()->count(),
            'used_capacity' => $item->used_capacity,
            'used_supply' => $item->used_supply,
            'used_training_supply' => $item->used_training_supply,
            'is_capital' => $item->isCapital(),
            'focus' => FocusManager::of($item),
            'decor' => DecorManager::of($item),
            'planets' => $this->planets($item->user),
            'resources' => $this->resources($item),
            'units' => $this->units($item),
            'grids' => $this->grids($item),
        ];
    }

    /**
     * Only what a fleet needs which starts from this planet.
     *
     * @return array
     */
    public function origin(Planet $planet, Planet $target)
    {
        $planet->stocks->each->setRelation('planet', $planet);

        return [
            'id' => $planet->id,
            'display_name' => $planet->display_name,
            'resource_id' => $planet->resource_id,
            'is_capital' => $planet->isCapital(),
            'travel_time' => $planet->travelTimeTo($target),
            'resources' => $this->resources($planet),
            'units' => $this->units($planet),
        ];
    }

    /**
     * Get the planets.
     *
     * @return array
     */
    protected function planets(User $user)
    {
        return $user->findPlanetsOrderByName()
            ->transform(function (Planet $planet) {
                return [
                    'id' => $planet->id,
                    'resource_id' => $planet->resource_id,
                    'name' => $planet->display_name,
                ];
            });
    }

    /**
     * Get the resources.
     *
     * @return array
     */
    protected function resources(Planet $planet)
    {
        $stocks = $planet->stocks->keyBy('resource_id');

        return Resource::newModelInstance()
            ->findAllOrderBySortOrder()
            ->transform(function (Resource $resource) use ($planet, $stocks) {
                $userResource = $planet->isCapital()
                    ? $planet->user->resources->firstWhere('id', $resource->id)
                    : null;

                return [
                    'id' => $resource->id,
                    'name' => $resource->translation('name'),
                    'description' => $resource->translation('description'),
                    'quantity' => $stocks->has($resource->id)
                        ? $stocks->get($resource->id)->quantity
                        : 0,
                    'storage' => $userResource
                        ? $userResource->pivot->quantity
                        : 0,
                ];
            });
    }

    /**
     * Get the units.
     *
     * @return array
     */
    protected function units(Planet $planet)
    {
        $populations = $planet->populations->keyBy('unit_id');

        return app(TechnologyManager::class)->tune($planet->user, Unit::newModelInstance()->findAllOrderBySortOrder())
            ->transform(function (Unit $unit) use ($planet, $populations) {
                $userUnit = $planet->isCapital()
                    ? $planet->user->units->firstWhere('id', $unit->id)
                    : null;

                return [
                    'id' => $unit->id,
                    'name' => $unit->translation('name'),
                    'type' => $unit->type,
                    'speed' => $unit->speed,
                    'attack' => $unit->attack,
                    'description' => $unit->translation('description'),
                    'capacity' => $unit->capacity,
                    'detection' => $unit->detection,
                    'quantity' => $populations->has($unit->id)
                        ? $populations->get($unit->id)->quantity
                        : 0,
                    'storage' => $userUnit
                        ? $userUnit->pivot->quantity
                        : 0,
                ];
            });
    }

    /**
     * Get the grids.
     *
     * @return array
     */
    protected function grids(Planet $planet)
    {
        return $planet->findGrids()
            ->loadMissing('building', 'construction.building')
            ->map(function (Grid $grid) {
                return [
                    'id' => $grid->id,
                    'building_id' => $grid->building_id,
                    'name' => ($grid->construction?->building ?? $grid->building)?->translation('name'),
                    'x' => $grid->x,
                    'y' => $grid->y,
                    'level' => $grid->level,
                    'masterwork' => (int) $grid->masterwork,
                    'type' => $grid->type,
                    'construction' => $grid->construction
                        ? [
                            'building_id' => $grid->construction->building_id,
                            'level' => $grid->construction->level,
                            'remaining' => $grid->construction->remaining,
                        ]
                        : null,
                    'upgrade' => $grid->upgrade
                        ? [
                            'level' => $grid->upgrade->level,
                            'remaining' => $grid->upgrade->remaining,
                        ]
                        : null,
                    'training' => $grid->training
                        ? [
                            'remaining' => $grid->training->remaining,
                        ]
                        : null,
                ];
            });
    }
}
