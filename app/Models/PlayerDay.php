<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A day on which the player has played. There are no times and no addresses.
 *
 * @property int    $id
 * @property int    $user_id
 * @property string $day
 *
 * @mixin \Eloquent
 */
class PlayerDay extends Model
{
    use Relations\BelongsToUser;

    /**
     * {@inheritdoc}
     */
    public $timestamps = false;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id',
    ];
}
