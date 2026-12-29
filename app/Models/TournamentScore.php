<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The points of a player in a tournament.
 *
 * @property int      $id
 * @property int      $tournament_id
 * @property int      $user_id
 * @property int      $points
 * @property int      $stage
 * @property int|null $place
 *
 * @mixin \Eloquent
 */
class TournamentScore extends Model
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
        'points' => 'int',
        'stage' => 'int',
        'place' => 'int',
        'reached_at' => 'datetime',
    ];

    public function tournament()
    {
        return $this->belongsTo(Tournament::class);
    }
}
