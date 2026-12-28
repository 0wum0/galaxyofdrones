<?php

namespace App\Models\Queries;

use App\Models\Movement;
use Illuminate\Database\Eloquent\Builder;

trait FindIncomingUserAttackMovements
{
    /**
     * Find incoming user attack movements.
     *
     * @param array $columns
     *
     * @return \Illuminate\Database\Eloquent\Collection|\App\Models\Movement[]
     */
    public function findIncomingUserAttackMovements($columns = ['*'])
    {
        return $this->incomingUserAttackMovements()
            ->with('start', 'end', 'target.end')
            ->orderBy('ended_at')
            ->get($columns);
    }
}
