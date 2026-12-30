<?php

namespace App\Models\Queries;

use App\Models\Movement;

trait FindIncomingMovements
{
    /**
     * Find incoming movements.
     *
     * @param array $columns
     *
     * @return \Illuminate\Database\Eloquent\Collection|\App\Models\Movement[]
     */
    public function findIncomingMovements($columns = ['*'])
    {
        return $this->incomingMovements()
            ->with('start', 'end')
            ->whereNotIn('type', [
                Movement::TYPE_SCOUT, Movement::TYPE_INTERCEPT, Movement::TYPE_ESCORT, Movement::TYPE_SALVAGE,
                Movement::TYPE_SIEGE, Movement::TYPE_GUARD, Movement::TYPE_STATION, Movement::TYPE_JOIN, Movement::TYPE_MOON,
            ])->get($columns);
    }
}
