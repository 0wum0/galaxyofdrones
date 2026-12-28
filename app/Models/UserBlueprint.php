<?php

namespace App\Models;

use App\Game\DesignManager;
use Illuminate\Database\Eloquent\Model;

/**
 * A rare blueprint of the swarm. It unlocks a module for the drones.
 */
class UserBlueprint extends Model
{
    use Relations\BelongsToUser;

    /**
     * {@inheritdoc}
     */
    protected $table = 'blueprints';

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * {@inheritdoc}
     */
    protected static function booted()
    {
        static::saved(fn () => app(DesignManager::class)->forget());
        static::deleted(fn () => app(DesignManager::class)->forget());
    }
}
