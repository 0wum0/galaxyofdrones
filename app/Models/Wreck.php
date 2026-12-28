<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Wreck extends Model
{
    use Relations\BelongsToUser;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'resources' => 'array',
        'has_blackbox' => 'boolean',
        'is_asteroid' => 'boolean',
        'ended_at' => 'datetime',
    ];

    /**
     * Only the wrecks the player knows.
     *
     * @return Builder
     */
    public function scopeVisibleTo(Builder $query, User $user)
    {
        return $query->where('ended_at', '>', now())
            ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $user->id));
    }
}
