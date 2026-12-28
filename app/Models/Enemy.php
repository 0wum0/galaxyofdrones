<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Pirates or a boss on a free planet.
 */
class Enemy extends Model
{
    use Relations\BelongsToUser;

    /**
     * The pirates near a player. Everybody can attack them.
     *
     * @var int
     */
    const TYPE_PIRATE = 0;

    /**
     * The boss of an alliance. Only its members can attack it.
     *
     * @var int
     */
    const TYPE_BOSS = 1;
    const TYPE_SWARM = 2;

    /**
     * The number of the translated names.
     *
     * @var int
     */
    const NAME_COUNT = 6;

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
        'type' => 'int',
        'level' => 'int',
        'health' => 'int',
        'max_health' => 'int',
        'energy' => 'int',
        'experience' => 'int',
        'solarion' => 'int',
        'expires_at' => 'datetime',
    ];

    /**
     * Get the name of an enemy.
     *
     * @return string
     */
    public static function nameOf($type, $level)
    {
        return trans('messages.enemy.name.'.$type.'.'.(max(0, $level - 1) % static::NAME_COUNT));
    }

    /**
     * Get the name attribute.
     *
     * @return string
     */
    public function getNameAttribute()
    {
        return static::nameOf($this->type, $this->level);
    }

    /**
     * Is it a boss?
     *
     * @return bool
     */
    public function isBoss()
    {
        return $this->type === static::TYPE_BOSS;
    }

    /**
     * Is it a nest of the swarm?
     *
     * @return bool
     */
    public function isSwarm()
    {
        return $this->type === static::TYPE_SWARM;
    }

    /**
     * Is the user allowed to attack it?
     *
     * @return bool
     */
    public function isAttackableBy(User $user)
    {
        return ! $this->isBoss() || $this->alliance_id == $user->alliance_id;
    }

    public function planet()
    {
        return $this->belongsTo(Planet::class);
    }

    public function alliance()
    {
        return $this->belongsTo(Alliance::class);
    }

    public function damages()
    {
        return $this->hasMany(EnemyDamage::class);
    }
}
