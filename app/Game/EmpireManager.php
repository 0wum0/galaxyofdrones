<?php

namespace App\Game;

use App\Models\Construction;
use App\Models\Grid;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Population;
use App\Models\Training;
use App\Models\Upgrade;
use App\Models\User;
use Carbon\Carbon;

/**
 * Shows all planets of a player at once, so nobody has to visit every planet
 * to find a free field or a full storage.
 */
class EmpireManager
{
    /**
     * From this share on the storage counts as full.
     */
    const FULL_SHARE = .95;

    /**
     * @return array
     */
    public function state(User $user)
    {
        $planets = $user->findPlanetsOrderByName();
        $ids = $planets->modelKeys();
        $grids = Grid::whereIn('planet_id', $ids)->get(['id', 'planet_id', 'building_id', 'masterwork'])->groupBy('planet_id');
        $constructions = Construction::whereIn('grid_id', $grids->flatten()->pluck('id'))->pluck('grid_id')->flip();
        $upgrades = Upgrade::whereIn('grid_id', $grids->flatten()->pluck('id'))->pluck('grid_id')->flip();
        $trainings = Training::whereIn('grid_id', $grids->flatten()->pluck('id'))->pluck('grid_id')->flip();
        $ships = Population::whereIn('planet_id', $ids)->selectRaw('planet_id, SUM(quantity) AS ship_count')->groupBy('planet_id')->pluck('ship_count', 'planet_id');
        $threats = Movement::whereIn('end_id', $ids)
            ->where('user_id', '!=', $user->id)
            ->whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])
            ->where('ended_at', '>', Carbon::now())
            ->selectRaw('end_id, COUNT(*) AS threat_count')
            ->groupBy('end_id')
            ->pluck('threat_count', 'end_id');

        $eventManager = app(EventManager::class);

        return $planets->map(function (Planet $planet) use ($user, $grids, $constructions, $upgrades, $trainings, $ships, $threats, $eventManager) {
            $planet->setRelation('user', $user);
            $fields = $grids->get($planet->id, collect());
            $isCapital = $planet->id == $user->capital_id;
            $used = (int) round($planet->used_capacity);
            $supply = $planet->used_supply + $planet->used_training_supply;

            return [
                'id' => $planet->id,
                'name' => $planet->display_name,
                'resource_id' => $planet->resource_id,
                'x' => $planet->x,
                'y' => $planet->y,
                'is_capital' => $isCapital,
                'is_current' => $planet->id == $user->current_id,
                'focus' => FocusManager::badge($planet),
                'stars' => (int) $fields->sum('masterwork'),
                'fields' => $fields->count(),
                'free' => $fields->filter(fn (Grid $grid) => ! $grid->building_id && ! $constructions->has($grid->id))->count(),
                'builds' => $fields->filter(fn (Grid $grid) => $constructions->has($grid->id) || $upgrades->has($grid->id))->count(),
                'trainings' => $fields->filter(fn (Grid $grid) => $trainings->has($grid->id))->count(),
                'capacity' => (int) $planet->capacity,
                'used_capacity' => $used,
                'is_full' => $planet->capacity > 0 && $used >= $planet->capacity * static::FULL_SHARE,
                'supply' => (int) $planet->supply,
                'used_supply' => (int) $supply,
                'ships' => (int) $ships->get($planet->id, 0)
                    + ($isCapital ? (int) $user->units->sum('pivot.quantity') : 0),
                'mining_rate' => (int) round($planet->mining_rate * $eventManager->factor(EventManager::MINING)),
                'production_rate' => (int) round($planet->production_rate * $eventManager->factor(EventManager::ENERGY)),
                'threats' => (int) $threats->get($planet->id, 0),
            ];
        })
            ->sortByDesc('is_capital')
            ->values()
            ->all();
    }
}
