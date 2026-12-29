<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A question of a player to the team.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property string                          $category
 * @property string                          $subject
 * @property string                          $status
 * @property bool                            $is_unread
 * @property \Illuminate\Support\Carbon|null $answered_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property User                            $user
 *
 * @mixin \Eloquent
 */
class Ticket extends Model
{
    const CATEGORIES = ['game', 'bug', 'account', 'payment', 'player', 'other'];

    /**
     * Only the administrators can see these ones.
     */
    const PRIVATE_CATEGORIES = ['account', 'payment'];

    const STATUS_OPEN = 'open';
    const STATUS_ANSWERED = 'answered';
    const STATUS_CLOSED = 'closed';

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
        'is_unread' => 'bool',
        'answered_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function messages()
    {
        return $this->hasMany(TicketMessage::class);
    }
}
