<?php

namespace App\Models\Concerns;

use Carbon\Carbon;

trait HasVacation
{
    /**
     * Is the player on vacation?
     *
     * @return bool
     */
    public function isOnVacation()
    {
        return $this->vacation_until && $this->vacation_until->isFuture();
    }

    /**
     * Nothing is produced during the vacation, so the production starts at its
     * end. It also works if the vacation ends while nobody is looking.
     *
     * @return Carbon|null
     */
    public function producesSince(?Carbon $from)
    {
        if (! $from || ! $this->vacation_until || $this->vacation_until <= $from) {
            return $from;
        }

        return $this->vacation_until->copy()->min(Carbon::now());
    }
}
