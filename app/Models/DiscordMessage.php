<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A message which waits for the cronjob. Without a player it is for the channel of the game.
 */
class DiscordMessage extends Model
{
    use Relations\BelongsToUser;

    const UPDATED_AT = null;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at',
    ];
}
