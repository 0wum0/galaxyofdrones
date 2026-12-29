<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Something which was finished while the player was away.
 */
class AwayEntry extends Model
{
    use Relations\BelongsToUser;

    const UPDATED_AT = null;

    /**
     * {@inheritdoc}
     */
    protected $guarded = ['id', 'created_at'];
}
