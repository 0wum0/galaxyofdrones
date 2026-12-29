<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A player who has been invited by another one.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property int|null                        $friend_id
 * @property int                             $claimed
 * @property int                             $notified
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property User                            $user
 * @property User|null                       $friend
 *
 * @mixin \Eloquent
 */
class Referral extends Model
{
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
        'claimed' => 0,
        'notified' => 0,
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'claimed' => 'int',
        'notified' => 'int',
    ];

    /**
     * Get the player who has sent the invitation.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the invited player.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function friend()
    {
        return $this->belongsTo(User::class);
    }
}
