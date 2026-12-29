<?php

namespace App\Support\Payments;

use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * The payment page of Stripe. The card details never reach this server.
 */
class Stripe
{
    const URL = 'https://api.stripe.com/v1';

    /**
     * The webhook is too old after this time, in seconds.
     */
    const TOLERANCE = 300;

    public function isReady()
    {
        return (bool) preg_match('/^(sk|rk)_(live|test)_/', (string) config('game.shop.stripe_secret'))
            && str_starts_with((string) config('game.shop.stripe_webhook_secret'), 'whsec_');
    }

    public function isTest()
    {
        return ! str_contains((string) config('game.shop.stripe_secret'), '_live_');
    }

    /**
     * Create the payment page.
     *
     * @return array the number and the address
     */
    public function create(Purchase $purchase, $title, $returnUrl, $cancelUrl)
    {
        $session = $this->client()->withHeaders(['Idempotency-Key' => $purchase->token])->asForm()
            ->post(static::URL.'/checkout/sessions', [
                'mode' => 'payment',
                'line_items' => [[
                    'quantity' => 1,
                    'price_data' => [
                        'currency' => strtolower($purchase->currency),
                        'unit_amount' => $purchase->amount,
                        'product_data' => ['name' => $title],
                    ],
                ]],
                'client_reference_id' => $purchase->token,
                'locale' => app()->getLocale() === 'de' ? 'de' : 'en',
                'success_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
            ])->throw()->json();

        return [$session['id'], $session['url']];
    }

    /**
     * Ask if the player has paid.
     *
     * @return Payment
     */
    public function check(Purchase $purchase)
    {
        return $this->payment($this->client()
            ->get(static::URL.'/checkout/sessions/'.rawurlencode($purchase->reference))->throw()->json());
    }

    /**
     * Read the message of the provider.
     *
     * @return Payment|null
     */
    public function webhook(Request $request)
    {
        abort_unless($this->isSigned($request), 400);

        $event = json_decode($request->getContent(), true);
        $object = $event['data']['object'] ?? [];

        return match ($event['type'] ?? null) {
            'checkout.session.completed', 'checkout.session.async_payment_succeeded' => $this->payment($object),
            // Only if everything is returned.
            'charge.refunded' => ! empty($object['refunded']) ? $this->refund($object) : null,
            'charge.dispute.created' => $this->refund($object),
            default => null,
        };
    }

    protected function payment($session)
    {
        return new Payment(
            $session['client_reference_id'] ?? null,
            ($session['payment_status'] ?? null) === 'paid' ? Purchase::STATUS_PAID : Purchase::STATUS_OPEN,
            (int) ($session['amount_total'] ?? 0),
            strtoupper($session['currency'] ?? ''),
            is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null,
        );
    }

    protected function refund($object)
    {
        return new Payment(null, Purchase::STATUS_REFUNDED, (int) ($object['amount'] ?? 0),
            strtoupper($object['currency'] ?? ''), $object['payment_intent'] ?? null);
    }

    protected function isSigned(Request $request)
    {
        $secret = (string) config('game.shop.stripe_webhook_secret');
        $time = null;
        $signatures = [];

        foreach (explode(',', (string) $request->header('Stripe-Signature')) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');

            if ($key === 't') {
                $time = $value;
            } elseif ($key === 'v1') {
                $signatures[] = $value;
            }
        }

        if (! $secret || ! ctype_digit((string) $time) || abs(time() - (int) $time) > static::TOLERANCE) {
            return false;
        }

        $expected = hash_hmac('sha256', $time.'.'.$request->getContent(), $secret);

        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    protected function client()
    {
        return Http::withToken(config('game.shop.stripe_secret'))->timeout(20);
    }
}
