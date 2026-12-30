<?php

namespace App\Support\Payments;

use App\Models\Purchase;
use App\Support\AndroidApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The purchases of the app. Google takes the money, for example with Google Pay,
 * and the app only brings the receipt.
 */
class GooglePlay
{
    const API = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/';

    const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    const SCOPE = 'https://www.googleapis.com/auth/androidpublisher';

    public function isReady()
    {
        return (bool) $this->account();
    }

    /**
     * Google decides on its own who is a tester.
     */
    public function isTest()
    {
        return false;
    }

    /**
     * Older apps can not buy anything.
     */
    public function isUsable()
    {
        return AndroidApp::version() >= AndroidApp::WITH_GOOGLE;
    }

    /**
     * Get the name of a pack in the Play Console.
     *
     * @return string
     */
    public static function product($pack)
    {
        return "solarion_{$pack}";
    }

    /**
     * Google should not know the player, so it gets a name without a meaning.
     *
     * @return string
     */
    public static function name($userId)
    {
        return hash_hmac('sha256', "google-play-{$userId}", config('app.key'));
    }

    /**
     * Ask Google about a receipt of the app.
     *
     * @return array|null the purchase and its payment
     */
    public function read($receipt)
    {
        $response = $this->client()->get($this->url('purchases/productsv2/tokens/'.rawurlencode($receipt)));

        // Somebody has invented it, or it is very old.
        if (in_array($response->status(), [400, 404, 410], true)) {
            return null;
        }

        $data = $response->throw()->json();
        $item = $data['productLineItem'][0] ?? [];
        $purchase = Purchase::where('provider', 'google')->where('token', (string) ($data['obfuscatedExternalProfileId'] ?? ''))->first();

        if (! $purchase || ($item['productId'] ?? null) !== static::product($purchase->pack)) {
            return null;
        }

        $isPaid = ($data['purchaseStateContext']['purchaseState'] ?? null) === 'PURCHASED'
            && (int) ($item['productOfferDetails']['refundableQuantity'] ?? 1) > 0;

        // The price is the one of the Play Console in the currency of the player.
        return [$purchase, new Payment(
            $purchase->token,
            $isPaid ? Purchase::STATUS_PAID : Purchase::STATUS_OPEN,
            $purchase->amount,
            $purchase->currency,
            // A test purchase has no number.
            $data['orderId'] ?? 'test-'.sha1($receipt),
        )];
    }

    /**
     * The Solarion is delivered, so the player can buy the same pack again.
     * Google returns the money if this is missing.
     */
    public function consume(Purchase $purchase, $receipt)
    {
        $this->client()->withBody('', 'application/json')->post($this->url(
            'purchases/products/'.static::product($purchase->pack).'/tokens/'.rawurlencode($receipt).':consume'
        ))->throw();
    }

    /**
     * Get the payments of the last 30 days which were returned.
     *
     * @return Payment[]
     */
    public function refunds()
    {
        $payments = [];
        $page = null;

        do {
            $data = $this->client()->get($this->url('purchases/voidedpurchases'), array_filter(['token' => $page]))->throw()->json();
            $page = $data['tokenPagination']['nextPageToken'] ?? null;

            foreach ($data['voidedPurchases'] ?? [] as $item) {
                if (! empty($item['orderId'])) {
                    $payments[] = new Payment(null, Purchase::STATUS_REFUNDED, 0, '', $item['orderId']);
                }
            }
        } while ($page);

        return $payments;
    }

    /**
     * Google only sends its messages with another service, so we ask instead.
     */
    public function webhook(Request $request)
    {
        abort(404);
    }

    /**
     * Check the file of the service account.
     *
     * @return string|null the problem
     */
    public function problem($json)
    {
        $account = $this->account($json);

        if (! $account) {
            return 'Das ist nicht der ganze Inhalt der JSON-Datei des Dienstkontos.';
        }

        $response = rescue(fn () => $this->requestToken($account), null, false);

        return $response?->successful() ? null : 'Google nimmt dieses Dienstkonto nicht an. Lade die JSON-Datei neu herunter.';
    }

    /**
     * @return array|null
     */
    protected function account($json = null)
    {
        $data = json_decode((string) ($json ?? config('game.play.service_account')), true);

        return is_array($data) && is_string($data['client_email'] ?? null) && is_string($data['private_key'] ?? null)
            && openssl_pkey_get_private($data['private_key']) ? $data : null;
    }

    protected function client()
    {
        $account = $this->account();

        abort_unless($account, 404);

        $key = 'google-play-token-'.sha1($account['client_email'].$account['private_key']);
        $token = Cache::get($key);

        if (! $token) {
            $data = $this->requestToken($account)->throw()->json();
            $token = $data['access_token'];
            Cache::put($key, $token, max(60, (int) $data['expires_in'] - 300));
        }

        return Http::withToken($token)->acceptJson()->timeout(20);
    }

    protected function requestToken(array $account)
    {
        $encode = fn ($value) => rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
        $text = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$encode(json_encode([
            'iss' => $account['client_email'],
            'scope' => static::SCOPE,
            'aud' => static::TOKEN_URL,
            'iat' => time(),
            'exp' => time() + 3600,
        ]));

        openssl_sign($text, $signature, $account['private_key'], OPENSSL_ALGO_SHA256);

        return Http::asForm()->timeout(20)->post(static::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $text.'.'.$encode($signature),
        ]);
    }

    protected function url($path)
    {
        return static::API.config('game.android.package').'/'.$path;
    }
}
