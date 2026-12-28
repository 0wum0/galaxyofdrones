<?php

namespace App\Models\Queries;

use App\Models\Movement;

trait FindFleets
{
    /**
     * Find the own fleets on the way, the next arrival first.
     *
     * @param array $columns
     *
     * @return \Illuminate\Database\Eloquent\Collection|\App\Models\Movement[]
     */
    public function findFleets($columns = ['*'])
    {
        return Movement::with('start', 'end')
            ->where('user_id', $this->id)
            ->orderBy('ended_at')
            ->orderBy('id')
            ->get($columns);
    }
}
