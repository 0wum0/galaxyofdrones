<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Something which starts by itself as soon as its building is free.
 */
class QueueItem extends Model
{
    use Relations\BelongsToGrid,
        Relations\BelongsToUnit;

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
        'grid_id' => 'int',
        'unit_id' => 'int',
        'quantity' => 'int',
    ];
}
