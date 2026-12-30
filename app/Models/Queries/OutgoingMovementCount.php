<?php

namespace App\Models\Queries;

use App\Models\Movement;

trait OutgoingMovementCount
{
    /**
     * Get the outgoing movement count.
     *
     * @return int
     */
    public function outgoingMovementCount()
    {
        return $this->outgoingMovements()
            ->where('user_id', $this->user_id)
            ->whereNot(fn ($query) => $query->whereIn('type', [Movement::TYPE_GUARD, Movement::TYPE_STATION, Movement::TYPE_MOON])->where('is_joined', true))
            ->count();
    }
}
