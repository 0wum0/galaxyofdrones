<?php

namespace App\Models\Queries;

use App\Models\Movement;

trait FindOutgoingMovements
{
    /**
     * Find outgoing movements.
     *
     * @param array $columns
     *
     * @return \Illuminate\Database\Eloquent\Collection|\App\Models\Movement[]
     */
    public function findOutgoingMovements($columns = ['*'])
    {
        return $this->outgoingMovements()
            ->with('start', 'end')
            ->where('user_id', $this->user_id)
            ->whereNot(fn ($query) => $query->whereIn('type', [Movement::TYPE_GUARD, Movement::TYPE_STATION, Movement::TYPE_MOON])->where('is_joined', true))
            ->get($columns);
    }
}
