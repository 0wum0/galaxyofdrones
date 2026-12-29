<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AllianceWarScore extends Model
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
        'is_attacker' => 'bool',
        'points' => 'int',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
