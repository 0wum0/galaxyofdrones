<?php

namespace App\Game;

use App\Models\Movement;
use App\Models\Unit;
use App\Models\User;

/**
 * The repair drones and the recovery teams save a part of the lost drones
 * after a won battle.
 */
class RepairManager
{
    /**
     * The share of the losses which can be saved.
     */
    const MAX_SHARE = 0.3;

    /**
     * A repair drone takes care of so many other drones.
     */
    const DRONES = 10;

    /**
     * Get the loss rate with the help of the repair drones. Nothing can be saved in a lost battle.
     *
     * @param iterable $units the units with their quantities as [unit, quantity]
     * @param Movement|null $movement the fleet, its commander can save drones too
     * @param User|null $user the owner of the units, if there is no fleet
     *
     * @return float
     */
    public function rate($rate, iterable $units, ?Movement $movement = null, ?User $user = null)
    {
        if ($rate < 1) {
            $rate *= app(TechnologyManager::class)->saving($movement ? $movement->user : $user, TechnologyManager::RECOVERY);
        }

        if ($movement && $rate < 1) {
            $rate *= 1 - app(CommanderManager::class)->bonus($movement, CommanderManager::RESCUE);
        }

        $helpers = 0;
        $others = 0;

        foreach ($units as [$unit, $quantity]) {
            if ($unit->ability === Unit::ABILITY_REPAIR) {
                $helpers += $quantity;
            } else {
                $others += $quantity;
            }
        }

        if (! $helpers || ! $others || $rate >= 1) {
            return $rate;
        }

        return $rate * (1 - static::MAX_SHARE * min(1, $helpers * static::DRONES / $others));
    }
}
