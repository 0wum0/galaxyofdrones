<?php

namespace App\Models;

use App\Game\MegastructureManager;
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
    ];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'level' => 'int',
        'energy' => 'int',
        'material' => 'int',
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
     * Get the alliance.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function alliance()
    {
        return $this->belongsTo(Alliance::class);
    }
}
