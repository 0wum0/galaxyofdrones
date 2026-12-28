<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Movement.
 *
 * @property int                                                             $id
 * @property int                                                             $start_id
 * @property int                                                             $end_id
 * @property int                                                             $user_id
 * @property int                                                             $type
 * @property \Illuminate\Support\Carbon                                      $ended_at
 * @property \Illuminate\Support\Carbon|null                                 $created_at
 * @property \Illuminate\Support\Carbon|null                                 $updated_at
 * @property \App\Models\Planet                                              $end
 * @property int                                                             $remaining
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Resource[] $resources
 * @property \App\Models\Planet                                              $start
 * @property \Illuminate\Database\Eloquent\Collection|\App\Models\Unit[]     $units
 * @property \App\Models\User                                                $user
 *
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement query()
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement whereEndId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement whereEndedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement whereStartId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement whereType($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|\App\Models\Movement whereUserId($value)
 * @mixin \Eloquent
 */
class Movement extends Model
{
    use HasFactory,
        Behaviors\Timeable,
        Queries\FindResourcesOrderBySortOrder,
        Queries\FindUnitsOrderBySortOrder,
        Relations\BelongsToEnd,
        Relations\BelongsToStart,
        Relations\BelongsToUser;

    /**
     * The scout type.
     *
     * @var int
     */
    const TYPE_SCOUT = 0;

    /**
     * The attack type.
     *
     * @var int
     */
    const TYPE_ATTACK = 1;

    /**
     * The occupy type.
     *
     * @var int
     */
    const TYPE_OCCUPY = 2;

    /**
     * The support type.
     *
     * @var int
     */
    const TYPE_SUPPORT = 3;

    /**
     * The transport type.
     *
     * @var int
     */
    const TYPE_TRANSPORT = 4;

    /**
     * The trade type.
     *
     * @var int
     */
    const TYPE_TRADE = 5;

    /**
     * The patrol type.
     *
     * @var int
     */
    const TYPE_PATROL = 6;

    /**
     * The intercept type. The fleet meets another one in space.
     *
     * @var int
     */
    const TYPE_INTERCEPT = 7;

    /**
     * The escort type. The fleet joins a convoy.
     *
     * @var int
     */
    const TYPE_ESCORT = 8;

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
        'ended_at' => 'datetime',
        'is_joined' => 'boolean',
    ];

    /**
     * Get the resources.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function resources()
    {
        return $this->belongsToMany(Resource::class)->withPivot('quantity');
    }

    /**
     * Get the units.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function units()
    {
        return $this->belongsToMany(Unit::class)->withPivot('quantity');
    }

    /**
     * Get the fleet which this one follows.
     */
    public function target()
    {
        return $this->belongsTo(self::class, 'target_id');
    }

    public function isAttack()
    {
        return in_array($this->type, [static::TYPE_ATTACK, static::TYPE_OCCUPY]);
    }

    /**
     * Every fleet with cargo is a convoy, also one with loot.
     */
    public function isConvoy()
    {
        return ! in_array($this->type, [static::TYPE_SCOUT, static::TYPE_ATTACK, static::TYPE_OCCUPY])
            && $this->resources->isNotEmpty();
    }

    /**
     * Get the point where the fleet started.
     */
    public function origin()
    {
        return [(int) ($this->start_x ?? $this->start->x), (int) ($this->start_y ?? $this->start->y)];
    }

    /**
     * Get the point where the fleet arrives.
     */
    public function destination()
    {
        return [(int) ($this->end_x ?? $this->end->x), (int) ($this->end_y ?? $this->end->y)];
    }

    /**
     * Get the point where the fleet is at the time.
     */
    public function position($time = null)
    {
        $total = max(1, $this->created_at->diffInSeconds($this->ended_at, false));
        $progress = min(1, max(0, $this->created_at->diffInSeconds($time ?: now(), false) / $total));
        [$startX, $startY] = $this->origin();
        [$endX, $endY] = $this->destination();

        return [
            (int) round($startX + ($endX - $startX) * $progress),
            (int) round($startY + ($endY - $startY) * $progress),
        ];
    }
}
