<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The public link to a battle, it shows the view of the player who shares it.
 *
 * @property int                             $id
 * @property int                             $battle_log_id
 * @property int                             $user_id
 * @property string                          $token
 * @property int                             $views
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property BattleLog                       $battleLog
 * @property User                            $user
 *
 * @mixin \Eloquent
 */
class BattleShare extends Model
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
    protected $attributes = [
        'views' => 0,
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'views' => 'int',
    ];

    /**
     * Get the battle.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function battleLog()
    {
        return $this->belongsTo(BattleLog::class);
    }
}
