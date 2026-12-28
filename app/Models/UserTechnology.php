<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The level of a technology. While the next level is researched, it has an end.
 */
class UserTechnology extends Model
{
    use Behaviors\Timeable,
        Relations\BelongsToUser;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * {@inheritdoc}
     */
    protected $attributes = [
        'level' => 0,
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'level' => 'int',
        'ended_at' => 'datetime',
    ];
}
