<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A battle report that was written by a language model, from the view of one
 * player.
 *
 * @property int                             $id
 * @property int                             $battle_log_id
 * @property int                             $user_id
 * @property array|null                      $texts
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 *
 * @mixin \Eloquent
 */
class BattleStory extends Model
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
        'texts' => 'array',
    ];
}
