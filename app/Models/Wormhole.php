<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Wormhole extends Model
{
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
    ];
}
