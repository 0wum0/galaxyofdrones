<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A sold offer of the market.
 */
class MarketSale extends Model
{
    const UPDATED_AT = null;

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at',
    ];
}
