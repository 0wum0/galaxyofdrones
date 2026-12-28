<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Resources or units for sale. They have already left the seller.
 */
class MarketOffer extends Model
{
    use Relations\BelongsToUser;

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
        'price' => 'int',
        'expires_at' => 'datetime',
    ];

    /**
     * Get the resource.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function resource()
    {
        return $this->belongsTo(Resource::class);
    }

    /**
     * Get the unit.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Get the offered resource or unit.
     *
     * @return \App\Models\Resource|\App\Models\Unit
     */
    public function getItemAttribute()
    {
        return $this->resource_id ? $this->resource : $this->unit;
    }

    /**
     * Only the offers that can be bought.
     */
    public function scopeOpen(Builder $query)
    {
        $query->where('expires_at', '>', Carbon::now());
    }
}
