<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Models\Building;
use App\Models\Grid;
use App\Models\QueueItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The player plans upgrades and units in advance. Everything is paid when it
 * starts, so a planned item waits until there is enough energy and space.
 */
class QueueManager
{
    /**
     * The upgrades and the trainings of a building have their own queues.
     */
    const LIMIT = 5;

    const WAITS_FOR_ENERGY = 'energy';

    const WAITS_FOR_SUPPLY = 'supply';

    /**
     * Plan the next level of the building.
     */
    public function addUpgrade(Grid $grid)
    {
        $this->add($grid, function (Grid $grid) {
            if (! $this->nextUpgrade($grid)) {
                $this->fail('full');
            }

            return [];
        });
    }

    /**
     * Plan units.
     */
    public function addTraining(Grid $grid, Unit $unit, int $quantity)
    {
        $this->add($grid, function (Grid $grid) use ($unit, $quantity) {
            if ($this->trainings($grid)->count() >= static::LIMIT) {
                $this->fail('full');
            }

            // More than this never fits on the planet.
            if ($quantity * $unit->supply > $grid->planet->supply) {
                $this->fail('too_many');
            }

            return ['unit_id' => $unit->id, 'quantity' => $quantity];
        });
    }

    /**
     * Remove an item.
     */
    public function remove(QueueItem $item)
    {
        $item->delete();

        event(new PlanetUpdated($item->grid->planet_id));
    }

    /**
     * Start what waited for energy or space.
     */
    public function run()
    {
        foreach (QueueItem::distinct()->orderBy('grid_id')->pluck('grid_id') as $gridId) {
            try {
                $this->start($gridId);
            } catch (Throwable $e) {
                report($e);
            }
        }
    }

    /**
     * Start the next items of a building if it is free.
     */
    public function start($gridId)
    {
        if (! QueueItem::where('grid_id', $gridId)->exists()) {
            return;
        }

        DB::transaction(function () use ($gridId) {
            $grid = $this->lock($gridId);

            if (! $grid?->planet->user || ! $grid->building_id) {
                QueueItem::where('grid_id', $gridId)->delete();

                return;
            }

            if ($grid->planet->user->isOnVacation()) {
                return;
            }

            $this->startUpgrade($grid);
            $this->startTraining($grid);
        });
    }

    /**
     * Get the planned levels.
     *
     * @return array
     */
    public function upgradeState(Grid $grid)
    {
        $items = $this->upgrades($grid)->get();
        $level = $this->plannedLevel($grid) - $items->count();
        $next = $this->nextUpgrade($grid);

        return [
            'queue' => $items->map(fn (QueueItem $item, $i) => ['id' => $item->id] + $this->upgradeItem($grid, $level + $i + 1))->values(),
            'queue_next' => $next ? $this->upgradeItem($grid, $next) : null,
            'queue_waits_for' => $items->isEmpty() || $grid->upgrade ? null : static::WAITS_FOR_ENERGY,
        ];
    }

    /**
     * Get the planned units.
     *
     * @return array
     */
    public function trainingState(Grid $grid)
    {
        $items = $this->trainings($grid)->with('unit')->get();
        $first = $items->first();

        return [
            'queue' => $items->map(function (QueueItem $item) use ($grid) {
                $unit = $this->unit($grid, $item->unit);

                return [
                    'id' => $item->id,
                    'unit_id' => $unit->id,
                    'name' => $unit->translation('name'),
                    'quantity' => $item->quantity,
                    'cost' => $item->quantity * $unit->train_cost,
                    'time' => $item->quantity * $unit->train_time,
                ];
            })->values(),
            'is_queue_full' => $items->count() >= static::LIMIT,
            'queue_waits_for' => ! $first || $grid->training ? null : (
                $grid->planet->free_supply < $first->quantity * $first->unit->supply
                    ? static::WAITS_FOR_SUPPLY
                    : static::WAITS_FOR_ENERGY
            ),
        ];
    }

    /**
     * Add an item and start it if there is nothing else to do.
     */
    protected function add(Grid $grid, callable $values)
    {
        DB::transaction(function () use ($grid, $values) {
            $grid = $this->lock($grid->id);

            QueueItem::create(['grid_id' => $grid->id] + $values($grid));

            $this->start($grid->id);
        });

        event(new PlanetUpdated($grid->planet_id));
    }

    /**
     * The lock prevents that the same energy is used twice.
     *
     * @return Grid|null
     */
    protected function lock($gridId)
    {
        $grid = Grid::with('planet')->find($gridId);

        if ($grid) {
            $grid->planet->setRelation('user', User::whereKey($grid->planet->user_id)->lockForUpdate()->first());
        }

        return $grid;
    }

    protected function startUpgrade(Grid $grid)
    {
        $item = $this->upgrades($grid)->lockForUpdate()->first();

        if (! $item || $grid->upgrade) {
            return;
        }

        $building = $grid->upgradeBuilding();

        if (! $building) {
            $this->upgrades($grid)->delete();
        } elseif ($grid->planet->user->hasEnergy($building->construction_cost)) {
            app(UpgradeManager::class)->create($grid);
            $item->delete();

            event(new PlanetUpdated($grid->planet_id));
        }
    }

    protected function startTraining(Grid $grid)
    {
        $item = $this->trainings($grid)->with('unit')->lockForUpdate()->first();

        if (! $item || $grid->training) {
            return;
        }

        if ($grid->building->type != Building::TYPE_TRAINER) {
            $this->trainings($grid)->delete();

            return;
        }

        $unit = $this->unit($grid, $item->unit);

        if ($grid->planet->user->hasEnergy($item->quantity * $unit->train_cost)
            && $grid->planet->free_supply >= $item->quantity * $unit->supply) {
            app(TrainingManager::class)->create($grid, $unit, $item->quantity);
            $item->delete();

            event(new PlanetUpdated($grid->planet_id));
        }
    }

    protected function upgrades(Grid $grid)
    {
        return QueueItem::where('grid_id', $grid->id)->whereNull('unit_id')->orderBy('id');
    }

    protected function trainings(Grid $grid)
    {
        return QueueItem::where('grid_id', $grid->id)->whereNotNull('unit_id')->orderBy('id');
    }

    /**
     * Get the level after the last planned upgrade.
     */
    protected function plannedLevel(Grid $grid)
    {
        return $grid->level + ($grid->upgrade ? 1 : 0) + $this->upgrades($grid)->count();
    }

    /**
     * Get the level which can be planned next.
     */
    protected function nextUpgrade(Grid $grid)
    {
        if (! $grid->building_id || $this->upgrades($grid)->count() >= static::LIMIT) {
            return null;
        }

        $level = $this->plannedLevel($grid) + 1;

        return $level <= $grid->building->end_level ? $level : null;
    }

    protected function upgradeItem(Grid $grid, $level)
    {
        $building = $grid->currentBuilding()->replicate()->applyModifiers([
            'level' => $level,
            'construction_time_bonus' => $grid->planet->construction_time_bonus,
            'construction_cost_penalty' => $grid->planet->user->constructionPenalty(),
        ]);

        return [
            'level' => $level,
            'cost' => $building->construction_cost,
            'time' => $building->construction_time,
        ];
    }

    /**
     * Get the unit with the costs of this building.
     *
     * @return Unit
     */
    protected function unit(Grid $grid, Unit $unit)
    {
        $grid->building->applyModifiers(['level' => $grid->level]);

        return app(TechnologyManager::class)->tune($grid->planet->user, $unit)->applyModifiers([
            'train_time_bonus' => $grid->building->train_time_bonus,
            'train_cost_penalty' => $grid->planet->user->penalty_rate,
        ]);
    }

    protected function fail($key)
    {
        throw ValidationException::withMessages(['queue' => trans("messages.queue.{$key}", ['limit' => static::LIMIT])]);
    }
}
