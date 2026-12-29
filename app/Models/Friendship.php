<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Two players who are friends, or a request which is not answered yet.
 *
 * @property int                             $id
 * @property int                             $user_id     who has asked
 * @property int                             $friend_id
 * @property \Illuminate\Support\Carbon|null $accepted_at
 * @property User                            $user
 * @property User                            $friend
 *
 * @mixin \Eloquent
 */
class Friendship extends Model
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
        'user_id' => 'int',
        'friend_id' => 'int',
        'accepted_at' => 'datetime',
    ];

    public function friend()
    {
        return $this->belongsTo(User::class, 'friend_id');
    }

    /**
     * Everything of a player, no matter who has asked.
     */
    public function scopeOf(Builder $query, $userId)
    {
        $query->where(fn ($query) => $query->where('user_id', $userId)->orWhere('friend_id', $userId));
    }

    /**
     * @return int
     */
    public function otherId($userId)
    {
        return $this->user_id === (int) $userId ? $this->friend_id : $this->user_id;
    }
}
