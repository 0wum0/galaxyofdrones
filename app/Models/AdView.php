<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An ad which a player wanted to see. The token can only be used once.
 */
class AdView extends Model
{
    use Relations\BelongsToUser;

    /**
     * {@inheritdoc}
     */
    protected $guarded = ['id', 'created_at', 'updated_at'];

    /**
     * {@inheritdoc}
     */
    protected $casts = ['rewarded_at' => 'datetime'];
}
