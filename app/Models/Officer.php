<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An officer who works for the player for some days.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property string                          $type
 * @property int                             $percent     the share of the new resources
 * @property int                             $total       the energy or the resources until now
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $last_run_at
 * @property bool                            $is_finished does the player know about the end?
 * @property User                            $user
 *
 * @mixin \Eloquent
 */
class Officer extends Model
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
        'percent' => 'int',
        'total' => 'int',
        'expires_at' => 'datetime',
        'last_run_at' => 'datetime',
        'is_finished' => 'bool',
    ];

    /**
     * @return bool
     */
    public function isActive()
    {
        return (bool) $this->expires_at?->isFuture();
    }
}
