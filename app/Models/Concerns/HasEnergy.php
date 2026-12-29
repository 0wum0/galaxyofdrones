<?php

namespace App\Models\Concerns;

use App\Game\EventManager;
use Carbon\Carbon;

trait HasEnergy
{
    /**
     * Get the energy attribute.
     *
     * @return int
     */
    public function getEnergyAttribute()
    {
        $energy = 0;

        if (! empty($this->attributes['energy'])) {
            $energy = $this->attributes['energy'];
        }

        $produced = round(
            ($this->production_rate - $this->upkeep_rate) / 3600 * app(EventManager::class)->seconds(EventManager::ENERGY, $this->producesSince($this->last_energy_changed))
        );

        return $energy + $produced;
    }

    /**
     * Has energy?
     *
     * @param int $energy
     *
     * @return bool
     */
    public function hasEnergy($energy)
    {
        return $this->energy >= $energy;
    }

    /**
     * Increment the energy.
     *
     * @param int $amount
     */
    public function incrementEnergy($amount)
    {
        $this->update([
            'energy' => $this->energy + $amount,
            'last_energy_changed' => Carbon::now(),
        ]);
    }

    /**
     * Decrement the energy.
     *
     * @param int $amount
     */
    public function decrementEnergy($amount)
    {
        $this->update([
            'energy' => max(0, $this->energy - $amount),
            'last_energy_changed' => Carbon::now(),
        ]);
    }
}
