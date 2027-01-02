<?php

namespace App\Models\Concerns;

use App\Game\MasterworkManager;

/**
 * The stars of a building with the highest level. They rest while the building
 * is damaged.
 */
trait HasMasterwork
{
    /**
     * Get the stars.
     *
     * @return int
     */
    public function stars()
    {
        return (int) ($this->modifiers['masterwork'] ?? 0);
    }

    /**
     * Is it a masterwork of this type?
     *
     * @param int|null $type
     *
     * @return bool
     */
    protected function isMasterwork($type = null)
    {
        return ! empty($this->modifiers['masterwork'])
            && ! $this->hasLowerLevel()
            && ($type === null || $this->type == $type);
    }

    /**
     * Get the factor of the values.
     *
     * @return float
     */
    protected function masterworkFactor()
    {
        return $this->isMasterwork() ? 1 + MasterworkManager::bonus($this->modifiers['masterwork']) : 1;
    }

    /**
     * Make the time which is left shorter.
     *
     * @param float|null $bonus
     *
     * @return float|null
     */
    protected function masterworkSaving($bonus)
    {
        return $bonus ? round(1 - (1 - $bonus) * (1 - MasterworkManager::bonus($this->modifiers['masterwork'])), 3) : $bonus;
    }
}
