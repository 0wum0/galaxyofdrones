<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The highest claimed tier of an achievement.
 */
class UserAchievement extends Model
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
        'tier' => 'int',
    ];
}
