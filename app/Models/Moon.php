<?php

namespace App\Models;

use App\Game\SensorManager;
use Illuminate\Database\Eloquent\Model;

/**
 * The moon of a planet. It has an own owner and own buildings.
 */
class Moon extends Model
{
    use Behaviors\Timeable,
        Relations\BelongsToUser;

    const MINE = 'mine';
    const REACTOR = 'reactor';
    const RADAR = 'radar';
    const FORTRESS = 'fortress';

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
        'mine' => 0,
        'reactor' => 0,
        'radar' => 0,
        'fortress' => 0,
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'type' => 'int',
        'x' => 'int',
        'y' => 'int',
        'mine' => 'int',
        'reactor' => 'int',
        'radar' => 'int',
        'fortress' => 'int',
        'ended_at' => 'datetime',
        'protected_until' => 'datetime',
    ];

    /**
     * {@inheritdoc}
     */
    protected static function booted()
    {
        static::saved(fn () => app(SensorManager::class)->forget());
    }

    /**
     * Get the planet.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function planet()
    {
        return $this->belongsTo(Planet::class);
    }

    /**
     * Get the name.
     *
     * @return string
     */
    public function getNameAttribute()
    {
        return trans('messages.moon.name', ['planet' => $this->planet->display_name]);
    }
}
