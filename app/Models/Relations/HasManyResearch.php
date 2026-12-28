<?php

namespace App\Models\Relations;

use App\Models\Research;
use App\Models\UserTechnology;

trait HasManyResearch
{
    /**
     * Get the researches.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function researches()
    {
        return $this->hasMany(Research::class);
    }

    /**
     * Get the technologies.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function technologies()
    {
        return $this->hasMany(UserTechnology::class);
    }
}
