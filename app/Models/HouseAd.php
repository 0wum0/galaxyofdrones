<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An ad of our own, without any other service.
 */
class HouseAd extends Model
{
    /**
     * {@inheritdoc}
     */
    protected $guarded = ['id', 'created_at', 'updated_at'];

    /**
     * {@inheritdoc}
     */
    protected $casts = ['is_enabled' => 'boolean'];
}
