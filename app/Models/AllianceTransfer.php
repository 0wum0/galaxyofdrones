<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Something which a member has given to another one or to the alliance.
 */
class AllianceTransfer extends Model
{
    const UPDATED_AT = null;

    const ENERGY = 'energy';
    const DEPOSIT = 'deposit';
    const PAYOUT = 'payout';
    const WORKS = 'works';
    const ALERT = 'alert';
    const SHIELD = 'shield';
    const RESOURCES = 'resources';
    const UNITS = 'units';

    /**
     * {@inheritdoc}
     */
    protected $guarded = [
        'id', 'created_at',
    ];

    /**
     * Get the member who has given it.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function sender()
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Get the member who has got it, nobody if it was for the alliance.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function recipient()
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}
