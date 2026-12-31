<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A smartwatch which may play for its player.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property string                          $name
 * @property string                          $token_hash
 * @property string|null                     $push_hash
 * @property \Illuminate\Support\Carbon|null $last_used_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \App\Models\User                $user
 *
 * @mixin \Eloquent
 */
class Wearable extends Model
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
    protected $hidden = [
        'token_hash', 'push_hash',
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'last_used_at' => 'datetime',
    ];

    /**
     * {@inheritdoc}
     */
    protected static function booted()
    {
        static::deleted(fn (self $wearable) => $wearable->push_hash
            && PushSubscription::where('user_id', $wearable->user_id)->where('hash', $wearable->push_hash)->delete());
    }
}
