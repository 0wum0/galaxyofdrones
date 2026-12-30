<?php

namespace App\Models;

use App\Game\DiscoveryManager;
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
     * The salvage type.
     *
     * @var int
     */
    const TYPE_SALVAGE = 9;

    /**
     * The freighters of the market bring the goods to the mothership of the buyer.
     *
     * @var int
     */
    const TYPE_DELIVERY = 10;

    /**
     * The attack on a megastructure.
     *
     * @var int
     */
    const TYPE_SIEGE = 11;

    /**
     * The ships which guard a megastructure.
     *
     * @var int
     */
    const TYPE_GUARD = 12;

    /**
     * A fleet which protects the planet of an ally.
     *
     * @var int
     */
    const TYPE_STATION = 13;

    /**
     * A fleet which attacks a planet together with the fleet it follows.
     *
     * @var int
     */
    const TYPE_JOIN = 14;

    /**
     * The fleet lands on a moon, attacks it or keeps watch there.
     *
     * @var int
     */
    const TYPE_MOON = 15;

    /**
     * These fleets fly between two planets and can use a wormhole.
     *
     * @var int[]
     */
    const ROUTE_TYPES = [
        self::TYPE_SCOUT, self::TYPE_ATTACK, self::TYPE_OCCUPY, self::TYPE_SUPPORT, self::TYPE_TRANSPORT, self::TYPE_TRADE, self::TYPE_PATROL,
        self::TYPE_DELIVERY,
    ];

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
     * Get the commander who leads the fleet.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne
     */
    public function commander()
    {
        return $this->hasOne(Commander::class);
    }

    /**
     * Get the megastructure of a siege or a guard.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function megastructure()
    {
        return $this->belongsTo(Megastructure::class);
    }

    /**
     * Get the moon where the fleet lands, fights or keeps watch.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function moon()
    {
        return $this->belongsTo(Moon::class);
    }

    /**
     * Get the planet of the ally which the fleet protects.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function guarded()
    {
        return $this->belongsTo(Planet::class, 'guarded_id');
    }

    /**
     * Get the fleet which this one follows.
     */
    public function target()
    {
        return $this->belongsTo(self::class, 'target_id');
    }

    /**
     * Get the fleets which attack together with this one.
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function partners()
    {
        return $this->hasMany(self::class, 'target_id')->where('type', static::TYPE_JOIN);
    }

    public function isAttack()
    {
        return in_array($this->type, [static::TYPE_ATTACK, static::TYPE_OCCUPY]);
    }

    /**
     * Is the fleet on the way to fight at its destination?
     */
    public function isHostile()
    {
        return $this->isAttack() || in_array($this->type, [static::TYPE_SIEGE, static::TYPE_JOIN, static::TYPE_MOON]);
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
     * Get the passage through a wormhole.
     *
     * @return int[]|null the entry x and y and the exit x and y
     */
    public function passage()
    {
        return $this->via_x === null
            ? null
            : [(int) $this->via_x, (int) $this->via_y, (int) $this->out_x, (int) $this->out_y];
    }

    /**
     * Get the straight parts of the way.
     *
     * @return array[] the start, the end and the seconds from now when the part begins and ends
     */
    public function segments($time = null)
    {
        $total = max(1, $this->created_at->diffInSeconds($this->ended_at, false));
        $elapsed = $this->created_at->diffInSeconds($time ?: now(), false);
        $start = $this->origin();
        $end = $this->destination();
        $passage = $this->passage();

        if (! $passage) {
            return [[$start, $end, -$elapsed, $total - $elapsed]];
        }

        $entry = array_slice($passage, 0, 2);
        $exit = array_slice($passage, 2);
        $before = hypot($entry[0] - $start[0], $entry[1] - $start[1]);
        $after = hypot($end[0] - $exit[0], $end[1] - $exit[1]);
        $middle = $total * $before / max(1, $before + $after);

        return [
            [$start, $entry, -$elapsed, $middle - $elapsed],
            [$exit, $end, $middle - $elapsed, $total - $elapsed],
        ];
    }

    /**
     * Get the part of the way where the fleet is now.
     *
     * @return array
     */
    public function segment($time = null)
    {
        $segments = $this->segments($time);

        return $segments[0][3] > 0 ? $segments[0] : end($segments);
    }

    /**
     * Get the point where the fleet is at the time.
     */
    public function position($time = null)
    {
        [$start, $end, $from, $to] = $this->segment($time);
        $progress = min(1, max(0, -$from / max(0.001, $to - $from)));

        return [
            (int) round($start[0] + ($end[0] - $start[0]) * $progress),
            (int) round($start[1] + ($end[1] - $start[1]) * $progress),
        ];
    }

    /**
     * Take the shortest way.
     */
    protected static function booted()
    {
        static::creating(function (self $movement) {
            if (! in_array($movement->type, static::ROUTE_TYPES)
                || $movement->start_id == $movement->end_id
                || $movement->start_x !== null
                || array_key_exists('via_x', $movement->attributes)
                || ! $movement->start
                || ! $movement->end) {
                return;
            }

            $passage = app(DiscoveryManager::class)->route(
                $movement->start->x, $movement->start->y, $movement->end->x, $movement->end->y
            )[1];

            if ($passage) {
                [$movement->via_x, $movement->via_y, $movement->out_x, $movement->out_y] = $passage;
            }
        });
    }
}
