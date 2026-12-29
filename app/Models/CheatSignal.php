<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Something unusual which the watch has seen.
 */
class CheatSignal extends Model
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
        'data' => 'array',
        'is_season' => 'bool',
        'closed_at' => 'datetime',
    ];

    /**
     * Get the player.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the other player if two are involved.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function other()
    {
        return $this->belongsTo(User::class, 'other_id');
    }
}
