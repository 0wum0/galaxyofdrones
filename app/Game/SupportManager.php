<?php

namespace App\Game;

use App\Models\Building;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\User;

/**
 * The buildings which help others: the repair dock and the research academy.
 */
class SupportManager
{
    /**
     * Get the share of the lost drones which the planet saves.
     *
     * @return float
     */
    public function repairBonus(Planet $planet)
    {
        return min(config('game.support.repair_limit') / 100, $this->sum($planet->grids(), 'repair_bonus'));
    }

    /**
     * Get the share of the research time which is left.
     *
     * @return float
     */
    public function researchFactor(User $user)
    {
        return 1 - min(config('game.support.research_limit') / 100, $this->sum(
            Grid::whereHas('planet', fn ($query) => $query->where('user_id', $user->id)), 'research_time_bonus'
        ));
    }

    /**
     * Add the values of the buildings.
     *
     * @return float
     */
    protected function sum($query, $name)
    {
        return (float) $query->with('building')
            ->whereHas('building', fn ($query) => $query->where('type', Building::TYPE_SUPPORT)->whereNotNull($name))
            ->get()
            ->sum(fn (Grid $grid) => $grid->building->replicate()->applyModifiers($grid->modifiers())->{$name});
    }
}
