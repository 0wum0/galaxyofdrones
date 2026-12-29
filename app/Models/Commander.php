<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A figure which leads a fleet of the player.
 */
class Commander extends Model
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
        'experience' => 'integer',
        'rests_until' => 'datetime',
    ];

    /**
     * Get the fleet which the commander leads. It is gone after the way home.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function movement()
    {
        return $this->belongsTo(Movement::class);
    }

    public function isResting()
    {
        return (bool) $this->rests_until?->isFuture();
    }
}
