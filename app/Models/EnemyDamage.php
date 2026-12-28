<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EnemyDamage extends Model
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
        'damage' => 'int',
    ];
}
