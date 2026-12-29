<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The places of a player on one day.
 *
 * @property int    $id
 * @property int    $user_id
 * @property string $day
 * @property int    $experience
 * @property int    $pve
 * @property int    $pvp
 * @property int    $planet
 *
 * @mixin \Eloquent
 */
class RankDay extends Model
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

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'experience' => 'int',
        'pve' => 'int',
        'pvp' => 'int',
        'planet' => 'int',
    ];
}
