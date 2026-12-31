<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Ships which left their planet because of an attack and can come back.
 *
 * @property int                             $id
 * @property int                             $user_id
 * @property int|null                        $movement_id
 * @property int                             $home_id
 * @property int                             $refuge_id
 * @property array                           $units       the quantities, keyed by the unit id
 * @property array                           $resources   the quantities, keyed by the resource id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Rescue extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $casts = [
        'units' => 'array',
        'resources' => 'array',
    ];

    public function home()
    {
        return $this->belongsTo(Planet::class, 'home_id');
    }

    public function refuge()
    {
        return $this->belongsTo(Planet::class, 'refuge_id');
    }

    public function movement()
    {
        return $this->belongsTo(Movement::class);
    }
}
