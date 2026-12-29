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
     * The boss of a chapter of the story. The level is the chapter, and only
     * its player can attack it.
     *
     * @var int
     */
    const TYPE_CAMPAIGN = 3;

    /**
     * A rift to the titan of the evening event. Everybody can attack it, and
     * all rifts share the strength of the titan.
     *
     * @var int
     */
    const TYPE_TITAN = 4;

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
        if ($type == static::TYPE_CAMPAIGN) {
            return trans("messages.campaign.chapters.{$level}.boss");
        }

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
     * Does it lead to the titan?
     *
     * @return bool
     */
    public function isTitan()
    {
        return $this->type === static::TYPE_TITAN;
    }

    /**
     * Does it belong to the story?
     *
     * @return bool
     */
    public function isCampaign()
    {
        return $this->type === static::TYPE_CAMPAIGN;
    }

    /**
     * Is the user allowed to attack it?
     *
     * @return bool
     */
    public function isAttackableBy(User $user)
    {
        if ($this->isCampaign()) {
            return $this->user_id == $user->id;
        }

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

    public function titan()
    {
        return $this->belongsTo(Titan::class);
    }

    public function damages()
    {
        return $this->hasMany(EnemyDamage::class);
    }
}
