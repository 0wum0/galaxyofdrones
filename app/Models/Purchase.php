<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Solarion which was bought with money. The amount is in cents.
 */
class Purchase extends Model
{
    use Relations\BelongsToUser;

    const STATUS_OPEN = 'open';
    const STATUS_PAID = 'paid';
    const STATUS_REFUNDED = 'refunded';

    /**
     * {@inheritdoc}
     */
    protected $guarded = ['id', 'created_at', 'updated_at'];

    /**
     * {@inheritdoc}
     */
    protected $casts = [
        'user_id' => 'int',
        'solarion' => 'int',
        'amount' => 'int',
        'consented_at' => 'datetime',
        'paid_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    /**
     * Get the price as a text.
     *
     * @return string
     */
    public function price()
    {
        return number_format($this->amount / 100, 2, ',', '.').' '.$this->currency;
    }
}
