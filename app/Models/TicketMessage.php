<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A message in a ticket.
 *
 * @property int       $id
 * @property int       $ticket_id
 * @property int|null  $user_id
 * @property bool      $is_team
 * @property string    $body
 * @property User|null $user
 *
 * @mixin \Eloquent
 */
class TicketMessage extends Model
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
    protected $casts = [
        'is_team' => 'bool',
        'device' => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
