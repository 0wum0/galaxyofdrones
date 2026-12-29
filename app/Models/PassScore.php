<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The points of a player in a pass.
 *
 * @property int         $id
 * @property int         $pass_id
 * @property int         $user_id
 * @property int         $points
 * @property string|null $day
 * @property int         $day_points
 * @property bool        $is_premium
 * @property int         $free_stage    the last claimed stage
 * @property int         $premium_stage
 *
 * @mixin \Eloquent
 */
class PassScore extends Model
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
        'points' => 'int',
        'day_points' => 'int',
        'is_premium' => 'bool',
        'free_stage' => 'int',
        'premium_stage' => 'int',
    ];

    public function pass()
    {
        return $this->belongsTo(Pass::class);
    }
}
