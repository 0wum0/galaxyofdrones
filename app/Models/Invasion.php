<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Invasion extends Model
{
    const STATE_RUNNING = 0;
    const STATE_WON = 1;
    const STATE_LOST = 2;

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
        'state' => self::STATE_RUNNING,
        'nest_count' => 0,
        'defeated_count' => 0,
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'state' => 'int',
        'nest_count' => 'int',
        'defeated_count' => 'int',
        'ended_at' => 'datetime',
    ];

    /**
     * Is it running?
     *
     * @return bool
     */
    public function isRunning()
    {
        return $this->state === static::STATE_RUNNING && $this->ended_at > Carbon::now();
    }

    /**
     * Get the living nests.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function nests()
    {
        return $this->hasMany(Enemy::class);
    }

    /**
     * Get the scores.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function scores()
    {
        return $this->hasMany(InvasionScore::class);
    }
}
