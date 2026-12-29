<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AllianceMessage extends Model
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
        'link' => 'array',
        'reactions' => 'array',
    ];

    /**
     * Get the alliance.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function alliance()
    {
        return $this->belongsTo(Alliance::class);
    }
}
