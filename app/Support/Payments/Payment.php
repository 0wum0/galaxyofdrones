<?php

namespace App\Support\Payments;

/**
 * What a provider knows about a payment. The amount is in cents.
 */
class Payment
{
    public function __construct(
        public readonly ?string $token,
        public readonly string $status,
        public readonly int $amount,
        public readonly string $currency,
        public readonly ?string $payment,
    ) {
    }
}
