<?php

namespace App\Models\Concerns;

use App\Game\TechnologyManager;
use App\Models\Building;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Collection;

trait HasUnit
{
    /**
     * Get the training units.
     *
     * @return Collection|Unit[]
     */
    public function trainingUnits()
    {
        $units = new Collection();

        if (! $this->building_id || $this->building->type != Building::TYPE_TRAINER) {
            return $units;
        }

        $this->building->applyModifiers([
            'level' => $this->level,
            'masterwork' => (int) $this->masterwork,
        ]);

        return app(TechnologyManager::class)->tune($this->planet->user, $this->planet->user->findUnitsOrderBySortOrder())
            ->transform(function (Unit $unit) {
                return $unit->applyModifiers([
                    'train_time_bonus' => $this->building->train_time_bonus,
                    'train_cost_penalty' => $this->planet->user->penalty_rate,
                ]);
            });
    }
}
