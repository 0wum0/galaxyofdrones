<?php

namespace App\Support\Payments;

use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The payment page of PayPal.
 */
class PayPal
{
    public function isReady()
    {
        return config('game.shop.paypal_client') && config('game.shop.paypal_secret') && config('game.shop.paypal_webhook');
    }

    public function isTest()
    {
        return (bool) config('game.shop.paypal_is_test');
    }

    /**
     * Create the payment page.
     *
     * @return array the number and the address
     */
    public function create(Purchase $purchase, $title, $returnUrl, $cancelUrl)
    {
        $order = $this->client()->withHeaders(['PayPal-Request-Id' => $purchase->token])
            ->post($this->url('/v2/checkout/orders'), [
                'intent' => 'CAPTURE',
                'purchase_units' => [[
                    'custom_id' => $purchase->token,
                    'description' => $title,
                    'amount' => [
                        'currency_code' => $purchase->currency,
                        'value' => number_format($purchase->amount / 100, 2, '.', ''),
                    ],
                ]],
                'payment_source' => ['paypal' => ['experience_context' => [
                    'locale' => app()->getLocale() === 'de' ? 'de-DE' : 'en-US',
                    'shipping_preference' => 'NO_SHIPPING',
                    'user_action' => 'PAY_NOW',
                    'return_url' => $returnUrl,
                    'cancel_url' => $cancelUrl,
                ]]],
            ])->throw()->json();

        $link = collect($order['links'] ?? [])->first(fn ($link) => in_array($link['rel'], ['payer-action', 'approve'], true));

        abort_unless($link, 502);

        return [$order['id'], $link['href']];
    }

    /**
     * The player has agreed, so the money is collected now.
     *
     * @return Payment
     */
    public function check(Purchase $purchase)
    {
        $path = '/v2/checkout/orders/'.rawurlencode($purchase->reference);
        $order = $this->client()->get($this->url($path))->throw()->json();

        if (($order['status'] ?? null) === 'APPROVED') {
            $response = $this->client()
                ->withHeaders(['PayPal-Request-Id' => "{$purchase->token}-capture", 'Prefer' => 'return=representation'])
                ->withBody('{}', 'application/json')
                ->post($this->url("{$path}/capture"));

            // Another request can be faster.
            $order = $response->successful() ? $response->json() : $this->client()->get($this->url($path))->throw()->json();
        }

        $capture = $order['purchase_units'][0]['payments']['captures'][0] ?? [];

        return $this->payment($capture, $purchase->token);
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
        $resource = $event['resource'] ?? [];

        switch ($event['event_type'] ?? null) {
            case 'CHECKOUT.ORDER.APPROVED':
                // The player has closed the browser too early.
                $purchase = Purchase::where('provider', 'paypal')->where('reference', $resource['id'] ?? '')->first();

                return $purchase ? $this->check($purchase) : null;
            case 'PAYMENT.CAPTURE.COMPLETED':
                $token = $resource['custom_id'] ?? Purchase::where('provider', 'paypal')
                    ->where('reference', $resource['supplementary_data']['related_ids']['order_id'] ?? '')->value('token');

                return $this->payment($resource, $token);
            case 'PAYMENT.CAPTURE.REFUNDED':
            case 'PAYMENT.CAPTURE.REVERSED':
                return $this->refund($resource);
        }

        return null;
    }

    protected function payment($capture, $token)
    {
        return new Payment(
            $token,
            ($capture['status'] ?? null) === 'COMPLETED' ? Purchase::STATUS_PAID : Purchase::STATUS_OPEN,
            $this->cents($capture),
            strtoupper($capture['amount']['currency_code'] ?? ''),
            $capture['id'] ?? null,
        );
    }

    /**
     * The refund only has a link to the payment.
     */
    protected function refund($resource)
    {
        $payment = null;

        foreach ($resource['links'] ?? [] as $link) {
            if (preg_match('~/captures/([A-Z0-9]+)$~', $link['href'] ?? '', $matches)) {
                $payment = $matches[1];
            }
        }

        $purchase = $payment ? Purchase::where('provider', 'paypal')->where('payment', $payment)->first() : null;

        // Only if everything is returned.
        return $purchase && $this->cents($resource) >= $purchase->amount
            ? new Payment(null, Purchase::STATUS_REFUNDED, $this->cents($resource), $purchase->currency, $payment)
            : null;
    }

    protected function cents($resource)
    {
        return (int) round((float) ($resource['amount']['value'] ?? 0) * 100);
    }

    /**
     * PayPal checks its own signature. The text must not be changed.
     */
    protected function isSigned(Request $request)
    {
        $content = $request->getContent();

        if (! is_array(json_decode($content, true)) || ! $request->header('PAYPAL-TRANSMISSION-SIG')) {
            return false;
        }

        $body = json_encode([
            'auth_algo' => $request->header('PAYPAL-AUTH-ALGO'),
            'cert_url' => $request->header('PAYPAL-CERT-URL'),
            'transmission_id' => $request->header('PAYPAL-TRANSMISSION-ID'),
            'transmission_sig' => $request->header('PAYPAL-TRANSMISSION-SIG'),
            'transmission_time' => $request->header('PAYPAL-TRANSMISSION-TIME'),
            'webhook_id' => config('game.shop.paypal_webhook'),
        ]);

        return $this->client()
            ->withBody(substr($body, 0, -1).',"webhook_event":'.$content.'}', 'application/json')
            ->post($this->url('/v1/notifications/verify-webhook-signature'))
            ->json('verification_status') === 'SUCCESS';
    }

    protected function client()
    {
        $client = (string) config('game.shop.paypal_client');
        $key = 'paypal-token-'.sha1($client.config('game.shop.paypal_secret').$this->url(''));

        $token = Cache::get($key);

        if (! $token) {
            $response = Http::withBasicAuth($client, config('game.shop.paypal_secret'))->asForm()->timeout(20)
                ->post($this->url('/v1/oauth2/token'), ['grant_type' => 'client_credentials'])->throw()->json();

            $token = $response['access_token'];
            Cache::put($key, $token, max(60, (int) $response['expires_in'] - 300));
        }

        return Http::withToken($token)->timeout(20);
    }

    protected function url($path)
    {
        return ($this->isTest() ? 'https://api-m.sandbox.paypal.com' : 'https://api-m.paypal.com').$path;
    }
}
