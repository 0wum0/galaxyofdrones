<?php

namespace App\Models\Queries;

use App\Models\Movement;
use Illuminate\Database\Eloquent\Builder;

trait IncomingUserAttackMovementCount
{
    /**
     * Get the incoming user attack movement count.
     *
     * @return int
     */
    public function incomingUserAttackMovementCount()
    {
        return $this->incomingUserAttackMovements()->count();
    }

    /**
     * Get the fleets which attack the planets or the convoys of the user.
     *
     * @return Builder
     */
    protected function incomingUserAttackMovements()
    {
        return Movement::where(function (Builder $query) {
            $query->whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])
                ->whereHas('end', fn (Builder $query) => $query->where('user_id', $this->id));
        })->orWhere(function (Builder $query) {
            $query->where('type', Movement::TYPE_INTERCEPT)
                ->whereHas('target', fn (Builder $query) => $query->where('user_id', $this->id));
        })->orWhere(function (Builder $query) {
            $query->where('type', Movement::TYPE_MOON)
                ->where('is_joined', false)
                ->where('user_id', '!=', $this->id)
                ->whereNotIn('user_id', $this->companions()->select('id'))
                ->whereHas('moon', fn (Builder $query) => $query->where('user_id', $this->id));
        })->when($this->alliance_id, fn (Builder $query) => $query->orWhere(function (Builder $query) {
            $query->where('type', Movement::TYPE_SIEGE)
                ->whereHas('megastructure', fn (Builder $query) => $query->where('alliance_id', $this->alliance_id));
        }));
    }
}
