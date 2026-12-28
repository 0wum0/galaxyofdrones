<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * A round of the game with an own galaxy. The table belongs to the main game.
 */
class Season extends Model
{
    const STATE_PLANNED = 0;
    const STATE_BUILDING = 1;
    const STATE_RUNNING = 2;
    const STATE_FINISHED = 3;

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
        'state' => self::STATE_PLANNED,
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'number' => 'int',
        'state' => 'int',
        'speed' => 'float',
        'size' => 'int',
        'bot_count' => 'int',
        'hold_time' => 'int',
        'starts_at' => 'datetime',
        'artifact_at' => 'datetime',
        'ended_at' => 'datetime',
        'artifact_planet_id' => 'int',
        'holder_id' => 'int',
        'held_since' => 'datetime',
    ];

    /**
     * Get the running season.
     *
     * @return static|null
     */
    public static function running()
    {
        return static::where('state', static::STATE_RUNNING)->orderByDesc('id')->first();
    }

    /**
     * When does the holder of the artifact win?
     *
     * @return Carbon|null
     */
    public function winsAt()
    {
        return $this->holder_id && $this->held_since
            ? $this->held_since->copy()->addSeconds($this->hold_time)->min($this->ended_at)
            : null;
    }

    public function results()
    {
        return $this->hasMany(SeasonResult::class);
    }
}
