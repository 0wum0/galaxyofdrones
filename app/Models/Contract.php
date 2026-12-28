<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A contract of the mercenary exchange. The reward is deposited.
 *
 * @property int            $id
 * @property string         $type
 * @property int            $user_id
 * @property int|null       $resource_id
 * @property int|null       $unit_id
 * @property int|null       $planet_id
 * @property int|null       $movement_id
 * @property int            $quantity
 * @property int            $delivered
 * @property int            $reward
 * @property int            $paid
 * @property Carbon|null    $expires_at
 * @property Resource|Unit  $item
 * @property User           $user
 * @property Planet|null    $planet
 */
class Contract extends Model
{
    use Relations\BelongsToPlanet,
        Relations\BelongsToUser;

    const TYPE_DELIVERY = 'delivery';

    const TYPE_SCOUT = 'scout';

    const TYPE_ESCORT = 'escort';

    /**
     * {@inheritdoc}
     */
    protected $attributes = [
        'quantity' => 1,
        'delivered' => 0,
        'paid' => 0,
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
        'quantity' => 'int',
        'delivered' => 'int',
        'reward' => 'int',
        'paid' => 'int',
        'expires_at' => 'datetime',
    ];

    public function resource()
    {
        return $this->belongsTo(Resource::class);
    }

    public function movement()
    {
        return $this->belongsTo(Movement::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Get the wanted item.
     *
     * @return Resource|Unit|null
     */
    public function getItemAttribute()
    {
        return $this->resource_id ? $this->resource : $this->unit;
    }

    /**
     * Get the missing quantity.
     *
     * @return int
     */
    public function getRemainingAttribute()
    {
        return $this->quantity - $this->delivered;
    }

    /**
     * Get the rest of the deposited reward.
     *
     * @return int
     */
    public function getDepositAttribute()
    {
        return $this->reward - $this->paid;
    }

    public function scopeOpen(Builder $query)
    {
        $query->where('expires_at', '>', Carbon::now());
    }

    /**
     * Nobody sees that others want to spy on the own planets or the ones of an ally.
     */
    public function scopeVisibleTo(Builder $query, User $user)
    {
        // A convoy which has arrived needs no protection.
        $query->where(fn ($query) => $query->whereNull('movement_id')
            ->orWhereHas('movement', fn ($query) => $query->where('ended_at', '>', Carbon::now())));

        $query->where(function ($query) use ($user) {
            $query->whereNull('planet_id')
                ->orWhereHas('planet', function ($query) use ($user) {
                    $query->whereNotNull('user_id')
                        ->where('user_id', '!=', $user->id)
                        ->when($user->alliance_id, fn ($query) => $query->whereHas('user', function ($query) use ($user) {
                            $query->whereNull('alliance_id')->orWhere('alliance_id', '!=', $user->alliance_id);
                        }));
                });
        });
    }
}
