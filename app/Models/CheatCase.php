<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Everything about a player who could cheat.
 */
class CheatCase extends Model
{
    const OPEN = 'open';
    const WATCHED = 'watched';
    const CLEAN = 'clean';
    const PUNISHED = 'punished';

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
        'told_at' => 'datetime',
        'decided_at' => 'datetime',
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
     * Get the member of the team who has decided.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function member()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Get the signals which count at the moment.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function signals()
    {
        return $this->hasMany(CheatSignal::class, 'user_id', 'user_id')->whereNull('closed_at');
    }
}
