<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A member asks the others for energy.
 */
class AllianceWish extends Model
{
    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at', 'updated_at',
    ];

    /**
     * Get the member who asks.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
