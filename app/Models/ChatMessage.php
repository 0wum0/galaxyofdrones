<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A message of the global chat. It belongs to the main game and is shown in
 * both galaxies.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property string                          $message
 * @property array|null                      $link
 * @property array|null                      $reactions the numbers of the players of every emoji
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property User                            $user
 *
 * @mixin \Eloquent
 */
class ChatMessage extends Model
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
        'link' => 'array',
        'reactions' => 'array',
    ];
}
