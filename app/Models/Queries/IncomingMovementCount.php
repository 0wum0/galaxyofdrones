<?php

namespace App\Models\Queries;

use App\Models\Movement;

trait IncomingMovementCount
{
    /**
     * Get the incoming movement count.
     *
     * @return int
     */
    public function incomingMovementCount()
    {
        return $this->incomingMovements()
            ->whereNotIn('type', [
                Movement::TYPE_SCOUT, Movement::TYPE_INTERCEPT, Movement::TYPE_ESCORT, Movement::TYPE_SALVAGE,
                Movement::TYPE_SIEGE, Movement::TYPE_GUARD, Movement::TYPE_STATION, Movement::TYPE_JOIN, Movement::TYPE_MOON,
            ])->count();
    }
}
