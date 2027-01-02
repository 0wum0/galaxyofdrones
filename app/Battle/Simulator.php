<?php

namespace App\Battle;

use App\Contracts\Battle\Simulator as SimulatorContract;
use App\Game\AidManager;
use App\Game\BattleManager;
use App\Game\CommanderManager;
use App\Game\DesignManager;
use App\Game\DiscoveryManager;
use App\Game\RepairManager;
use App\Game\StationManager;
use App\Game\StorageManager;
use App\Game\TechnologyManager;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\Grid;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Stock;
use App\Models\Unit;
use Illuminate\Support\Collection;

class Simulator implements SimulatorContract
{
    /**
     * The movement instance.
     *
     * @var Movement
     */
    protected $movement;

    /**
     * The stocks.
     *
     * @var \Illuminate\Database\Eloquent\Collection|Stock[]
     */
    protected $stocks;

    /**
     * The populations.
     *
     * @var \Illuminate\Database\Eloquent\Collection|Population[]
     */
    protected $populations;

    /**
     * The grids.
     *
     * @var \Illuminate\Database\Eloquent\Collection|Grid[]
     */
    protected $grids;

    /**
     * The battle log instance.
     *
     * @var BattleLog
     */
    protected $battleLog;

    /**
     * The fleets of the allies which protect the planet.
     *
     * @var \Illuminate\Support\Collection|Movement[]
     */
    protected $guards;

    /**
     * The other fleets of a group.
     *
     * @var \Illuminate\Support\Collection|Movement[]
     */
    protected $partners;

    /**
     * The attacker loss rate.
     *
     * @var float
     */
    protected $attackerLossRate;

    /**
     * The defender loss rate.
     *
     * @var float
     */
    protected $defenderLossRate;

    /**
     * The capacity.
     *
     * @var int
     */
    protected $capacity;

    /**
     * The heavy fighter count.
     *
     * @var int
     */
    protected $heavyFighterCount;

    /**
     * The battle manager instance.
     *
     * @var BattleManager
     */
    protected $battleManager;

    /**
     * The storage manager instance.
     *
     * @var StorageManager
     */
    protected $storageManager;

    /**
     * Constructor.
     */
    public function __construct(BattleManager $battleManager, StorageManager $storageManager)
    {
        $this->battleManager = $battleManager;
        $this->storageManager = $storageManager;
    }

    /**
     * Setup.
     */
    protected function setup(Movement $movement)
    {
        $this->movement = $movement;
        $this->partners = collect();
        $this->movement->start->load('user');
        $this->movement->end->load('user');

        $technologyManager = app(TechnologyManager::class);
        $technologyManager->tune($this->movement->user, $this->movement->units, movement: $this->movement);

        if ($this->movement->end->isCapital()) {
            $technologyManager->tune($this->movement->end->user, $this->movement->end->user->units);
        }

        $this->stocks = $this->movement->end->stocks()
            ->get()
            ->map(function (Stock $stock) {
                return $stock->setRelation('planet', $this->movement->end);
            });

        $this->populations = $this->movement->end->populations()
            ->with('unit')
            ->get()
            ->map(function (Population $population) {
                $population->setRelation('planet', $this->movement->end);
                $population->unit->applyModifiers([
                    'defense_bonus' => app(DiscoveryManager::class)->defenseBonus($this->movement->end),
                ]);

                return $population;
            });

        $this->grids = $this->movement->end->grids()
            ->with('building')
            ->whereNotNull('building_id')
            ->get()
            ->sortByDesc('building.type')
            ->map(function (Grid $grid) {
                $grid->setRelation('planet', $this->movement->end);
                $grid->building->applyModifiers($grid->modifiers() + [
                    'defense_bonus' => app(DiscoveryManager::class)->defenseBonus($this->movement->end),
                ]);

                return $grid;
            });

        $technologyManager->tune($this->movement->end->user, $this->movement->end->load('populations.unit')->populations->pluck('unit'));

        $this->guards = app(StationManager::class)->defenders($this->movement->end);
    }

    /**
     * {@inheritdoc}
     */
    public function scout(Movement $movement)
    {
        $this->setup($movement);

        if ($this->attackerDetection() < $this->defenderDetection()) {
            $this->battle();
        } else {
            $this->report();
        }

        return $this->battleLog;
    }

    /**
     * {@inheritdoc}
     */
    public function attack(Movement $movement, ?Collection $partners = null)
    {
        $this->setup($movement);
        $this->partners = collect($partners)->each(
            fn (Movement $fleet) => app(TechnologyManager::class)->tune($fleet->user, $fleet->units, movement: $fleet)
        );
        $this->battle();

        return $this->battleLog;
    }

    /**
     * {@inheritdoc}
     */
    public function occupy(Movement $movement)
    {
        $this->setup($movement);
        $this->battle();

        return $this->battleLog;
    }

    /**
     * Get the attacker detection.
     *
     * @return int
     */
    protected function attackerDetection()
    {
        return $this->movement->units->reduce(function ($carry, Unit $unit) {
            return $carry + $unit->detection * $unit->pivot->quantity;
        }, 0);
    }

    /**
     * Get the defender detection.
     *
     * @return int
     */
    protected function defenderDetection()
    {
        $detection = $this->movement->end->populations->reduce(function ($carry, Population $population) {
            return $carry + $population->unit->detection * $population->quantity;
        }, 0);

        if ($this->movement->end->isCapital()) {
            $detection = $this->movement->end->user->units->reduce(function ($carry, Unit $unit) {
                return $carry + $unit->detection * $unit->pivot->quantity;
            }, $detection);
        }

        $detection = $this->grids->reduce(function ($carry, Grid $grid) {
            return $carry + $grid->building->detection;
        }, $detection);

        $detection += $this->guards->sum(fn (Movement $fleet) => $fleet->units->sum(fn (Unit $unit) => $unit->detection * $unit->pivot->quantity));

        $technologyManager = app(TechnologyManager::class);
        $detection *= $technologyManager->factor($this->movement->end->user, TechnologyManager::COUNTER)
            * $technologyManager->saving($this->movement->user, TechnologyManager::CLOAK);

        // Hidden scouts are harder to find.
        return $detection * (1 - app(DesignManager::class)->average($this->movement->user, $this->movement->units, 'stealth'));
    }

    /**
     * Get all fleets of the attack.
     *
     * @return \Illuminate\Support\Collection|Movement[]
     */
    protected function fleets()
    {
        return collect([$this->movement])->concat($this->partners);
    }

    /**
     * Get the attacker attack.
     *
     * @return int
     */
    protected function attackerAttack()
    {
        return $this->fleets()->sum(
            fn (Movement $fleet) => $fleet->units->sum(fn (Unit $unit) => $unit->attack * $unit->pivot->quantity)
        );
    }

    /**
     * Get the defender defense.
     *
     * @return int
     */
    protected function defenderDefense()
    {
        $defense = $this->movement->end->populations->reduce(function ($carry, Population $population) {
            return $carry + $population->unit->defense * $population->quantity;
        }, 0);

        if ($this->movement->end->isCapital()) {
            $defense = $this->movement->end->user->units->reduce(function ($carry, Unit $unit) {
                return $carry + $unit->defense * $unit->pivot->quantity;
            }, $defense);
        }

        $defense += $this->guards->sum(fn (Movement $fleet) => $fleet->units->sum(fn (Unit $unit) => $unit->defense * $unit->pivot->quantity));

        // The shield breakers weaken the defense of the buildings.
        $breaker = app(DesignManager::class)->average($this->movement->user, $this->movement->units, 'breaker', 'attack');

        $defense += (1 - $breaker) * $this->grids->reduce(function ($carry, Grid $grid) {
            return $carry + $grid->building->defense;
        }, 0);

        return $defense * app(AidManager::class)->defenseFactor($this->movement->end->user);
    }

    /**
     * Get the loss rates of the attacker and the defender.
     *
     * @return float[]
     */
    public static function lossRates($attack, $defense)
    {
        if (! $defense) {
            return [0, 1];
        }

        $result = $attack / $defense;

        return $result < 1
            ? [1, sqrt($result) * $result]
            : [sqrt(1 / $result) / $result, 1];
    }

    /**
     * Battle.
     */
    protected function battle()
    {
        $attack = $this->attackerAttack();
        $defense = $this->defenderDefense();
        [$this->attackerLossRate, $this->defenderLossRate] = static::lossRates($attack, $defense);

        $this->battleLog = $this->battleManager->createLog(
            $this->movement, $this->attackerLossRate > $this->defenderLossRate
                ? BattleLog::WINNER_DEFENDER
                : BattleLog::WINNER_ATTACKER
        );

        $this->calculate();

        $isWon = $this->attackerLossRate <= $this->defenderLossRate;
        $commanderManager = app(CommanderManager::class);

        $this->fleets()->each(fn (Movement $fleet) => $commanderManager->fought(
            $fleet, $defense / max(1, $attack), $isWon, $this->attackerLossRate >= 1
        ));
        $this->guards->each(fn (Movement $fleet) => $commanderManager->fought(
            $fleet, $attack / max(1, $defense), ! $isWon, $this->defenderLossRate >= 1
        ));
    }

    /**
     * Report.
     */
    protected function report()
    {
        $this->attackerLossRate = 0;
        $this->defenderLossRate = 0;
        $this->battleLog = $this->battleManager->createLog($this->movement);

        $this->calculate();
    }

    /**
     * Calculate.
     */
    protected function calculate()
    {
        $this->capacity = 0;
        $this->heavyFighterCount = 0;

        $this->calculateAttackerUnits();
        $this->calculateDefenderUnits();

        $this->calculateResources();
        $this->calculateBuildings();
    }

    /**
     * Calculate the attacker units.
     */
    protected function calculateAttackerUnits()
    {
        // The report shows the ships of all attackers together.
        $total = [];

        foreach ($this->fleets() as $fleet) {
            $lossRate = app(RepairManager::class)->rate(
                $this->attackerLossRate, $fleet->units->map(fn (Unit $unit) => [$unit, $unit->pivot->quantity]), $fleet
            );

            foreach ($fleet->units as $unit) {
                $losses = round($unit->pivot->quantity * $lossRate);
                $unit->pivot->losses = $losses;

                $total[$unit->id] = [($total[$unit->id][0] ?? 0) + $unit->pivot->quantity, ($total[$unit->id][1] ?? 0) + $losses];

                $survivor = $unit->pivot->quantity - $losses;
                $this->capacity += $unit->capacity * $survivor;

                if ($unit->type == Unit::TYPE_HEAVY_FIGHTER) {
                    $this->heavyFighterCount += $survivor;
                }
            }
        }

        foreach ($total as $unitId => [$quantity, $losses]) {
            $this->battleLog->attackerUnits()->attach($unitId, [
                'owner' => BattleLog::OWNER_ATTACKER,
                'quantity' => $quantity,
                'losses' => $losses,
            ]);
        }
    }

    /**
     * Calculate the defender units.
     */
    protected function calculateDefenderUnits()
    {
        $lossRate = app(RepairManager::class)->rate(
            $this->defenderLossRate, $this->populations->map(fn (Population $population) => [$population->unit, $this->quantity($population)]),
            user: $this->movement->end->user,
            planet: $this->movement->end
        );

        // The report shows the ships of all defenders together.
        $total = [];

        foreach ($this->populations as $population) {
            $quantity = $this->quantity($population);

            if ($quantity) {
                $losses = round($quantity * $lossRate);
                $total[$population->unit_id] = [$quantity, $losses];

                if (! empty($losses)) {
                    $this->storageManager->decrementPopulation(
                        $population->planet, $population->unit, $losses
                    );
                }
            }
        }

        foreach ($this->guards as $fleet) {
            $quantities = $fleet->units->mapWithKeys(fn (Unit $unit) => [$unit->id => (int) $unit->pivot->quantity]);
            $losses = app(StationManager::class)->lose($fleet, $this->movement->end, $lossRate);

            foreach ($quantities as $unitId => $quantity) {
                $total[$unitId] = [($total[$unitId][0] ?? 0) + $quantity, ($total[$unitId][1] ?? 0) + $losses[$unitId]];
            }
        }

        foreach ($total as $unitId => [$quantity, $losses]) {
            $this->battleLog->defenderUnits()->attach($unitId, [
                'owner' => BattleLog::OWNER_DEFENDER,
                'quantity' => $quantity,
                'losses' => $losses,
            ]);
        }
    }

    /**
     * Get the quantity with the units of the mothership.
     *
     * @return int
     */
    protected function quantity(Population $population)
    {
        return $population->quantity + ($population->planet->isCapital()
            ? (int) $population->planet->user->units->firstWhere('id', $population->unit_id)?->pivot->quantity
            : 0);
    }

    /**
     * Calculate the resources.
     */
    protected function calculateResources()
    {
        $total = $this->stocks->reduce(function ($carry, Stock $stock) {
            return $carry + $stock->quantity;
        }, 0);

        if ($total > 0) {
            // The rest is safe in the vault.
            $share = app(TechnologyManager::class)->saving($this->movement->end->user, TechnologyManager::VAULT);
            $capacity = min(
                floor($total * $share), round($this->capacity * $this->defenderLossRate)
            );

            foreach ($this->stocks as $stock) {
                $quantity = $stock->quantity;

                if ($quantity) {
                    $losses = round($capacity * ($quantity / $total));

                    if (! empty($losses) || $this->battleLog->type == BattleLog::TYPE_SCOUT) {
                        $this->battleLog->resources()->attach($stock->resource_id, [
                            'quantity' => $quantity,
                            'losses' => $losses,
                        ]);

                        if (! empty($losses)) {
                            $stock->decrementQuantity($losses);
                        }
                    }
                }
            }
        }
    }

    /**
     * Calculate the buildings.
     */
    protected function calculateBuildings()
    {
        $damage = round($this->heavyFighterCount * $this->defenderLossRate);

        foreach ($this->grids as $grid) {
            $level = $grid->level;
            $losses = min($damage, $level);

            if (! empty($losses) || $grid->building->type == Building::TYPE_DEFENSIVE || $this->battleLog->type == BattleLog::TYPE_SCOUT) {
                $this->battleLog->buildings()->attach($grid->building_id, [
                    'level' => $level,
                    'losses' => $losses,
                ]);

                if (! empty($losses)) {
                    $grid->demolishBuilding($losses);
                }
            }

            $damage -= $losses;
        }
    }
}
