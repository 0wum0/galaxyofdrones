<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyTask extends Model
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
        'target' => 'int',
        'count' => 'int',
        'energy' => 'int',
        'experience' => 'int',
        'claimed_at' => 'datetime',
    ];
}
