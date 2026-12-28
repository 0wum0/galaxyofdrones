<?php

namespace App\Models;

use App\Game\MegastructureManager;
use App\Game\SiegeManager;
use Illuminate\Database\Eloquent\Model;

class Megastructure extends Model
{
    const GATE = 'gate';
    const SHIPYARD = 'shipyard';
    const DYSON = 'dyson';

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
        'level' => 0,
        'energy' => 0,
        'material' => 0,
        'health' => 100,
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'level' => 'int',
        'energy' => 'int',
        'material' => 'int',
        'health' => 'int',
        'damaged_at' => 'datetime',
        'protected_until' => 'datetime',
    ];

    /**
     * {@inheritdoc}
     */
    protected static function booted()
    {
        static::saved(fn () => app(MegastructureManager::class)->forget());

        static::deleted(function (Megastructure $structure) {
            app(MegastructureManager::class)->forget();

            if ($structure->alliance) {
                app(MegastructureManager::class)->syncAlliance($structure->alliance);
            }
        });
    }

    /**
     * Get the name attribute.
     *
     * @return string
     */
    public function getNameAttribute()
    {
        return trans("messages.megastructure.types.{$this->type}.name");
    }

    /**
     * Get the health in percent. It grows with the time.
     *
     * @return int
     */
    public function getCurrentHealthAttribute()
    {
        $hours = $this->damaged_at ? $this->damaged_at->diffInSeconds(now(), false) / 3600 : 0;

        return (int) min(100, $this->health + floor($hours * SiegeManager::REPAIR));
    }

    /**
     * Get the alliance.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function alliance()
    {
        return $this->belongsTo(Alliance::class);
    }
}
