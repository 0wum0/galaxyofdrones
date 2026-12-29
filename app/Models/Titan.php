<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * The giant boss of an event evening. All rifts lead to the same titan.
 *
 * @property int    $id
 * @property int    $level
 * @property int    $state
 * @property int    $health
 * @property int    $max_health
 * @property Carbon $ended_at
 *
 * @mixin \Eloquent
 */
class Titan extends Model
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
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'level' => 'int',
        'state' => 'int',
        'health' => 'int',
        'max_health' => 'int',
        'ended_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    /**
     * @return bool
     */
    public function isRunning()
    {
        return $this->state === static::STATE_RUNNING && $this->health > 0 && $this->ended_at > Carbon::now();
    }

    public function rifts()
    {
        return $this->hasMany(Enemy::class);
    }

    public function scores()
    {
        return $this->hasMany(TitanScore::class);
    }

    /**
     * @return string
     */
    public function getNameAttribute()
    {
        return Enemy::nameOf(Enemy::TYPE_TITAN, $this->level);
    }
}
