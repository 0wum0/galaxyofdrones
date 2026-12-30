<?php

namespace App\Support\Payments;

use App\Models\Purchase;
use App\Support\AppleApp;
use Illuminate\Http\Request;

/**
 * The purchases of the app for iPhone and iPad. Apple takes the money, for
 * example with Apple Pay, and signs the receipt which the app brings. So the
 * server can check it without asking Apple.
 */
class AppStore
{
    /**
     * The fingerprint of "Apple Root CA - G3".
     */
    const ROOT = '63343abfb89a6a03ebb57e9b3f5fa7be7c4f5c756f3017b3a8c488c3653e9179';

    /**
     * Apple marks the certificates which may sign receipts.
     */
    const LEAF_MARK = '1.2.840.113635.100.6.11.1';

    const ISSUER_MARK = '1.2.840.113635.100.6.2.1';

    public function isReady()
    {
        return AppleApp::isReady();
    }

    /**
     * Apple decides on its own who is a tester.
     */
    public function isTest()
    {
        return false;
    }

    /**
     * Read a receipt of the app.
     *
     * @return array|null the purchase and its payment
     */
    public function read($receipt)
    {
        $data = $this->transaction($receipt);
        $purchase = $data ? Purchase::where('provider', 'apple')->where('token', strtolower($data['appAccountToken'] ?? ''))->first() : null;

        if (! $purchase || ($data['productId'] ?? null) !== GooglePlay::product($purchase->pack)) {
            return null;
        }

        // The price is the one of the App Store in the currency of the player.
        return [$purchase, new Payment(
            $purchase->token,
            isset($data['revocationDate']) || ($data['quantity'] ?? 1) !== 1 ? Purchase::STATUS_OPEN : Purchase::STATUS_PAID,
            $purchase->amount,
            $purchase->currency,
            $this->number($data),
        )];
    }

    /**
     * The app does this itself after the answer.
     */
    public function consume(Purchase $purchase, $receipt)
    {
    }

    /**
     * Apple tells us if it has returned the money.
     *
     * @return Payment|null
     */
    public function webhook(Request $request)
    {
        abort_unless($this->isReady(), 404);

        $data = $this->verify($request->input('signedPayload'));

        abort_unless($data, 400);

        if (! in_array($data['notificationType'] ?? null, ['REFUND', 'REVOKE'], true)) {
            return null;
        }

        $transaction = $this->transaction($data['data']['signedTransactionInfo'] ?? null);

        return $transaction ? new Payment(null, Purchase::STATUS_REFUNDED, 0, '', $this->number($transaction)) : null;
    }

    /**
     * Get a transaction of our app.
     *
     * @return array|null
     */
    protected function transaction($token)
    {
        $data = $this->verify($token);
        $isAllowed = ($data['environment'] ?? null) === 'Production'
            // Only testers of our own team get there, and the people who check the app at Apple.
            || (($data['environment'] ?? null) === 'Sandbox' && config('game.apple.is_sandbox'));

        return $isAllowed && ($data['bundleId'] ?? null) === config('game.apple.bundle') && ! empty($data['transactionId']) ? $data : null;
    }

    protected function number(array $transaction)
    {
        return ($transaction['environment'] === 'Production' ? 'apple-' : 'test-').$transaction['transactionId'];
    }

    /**
     * Check the signature and that the certificate really comes from Apple.
     *
     * @return array|null the content
     */
    public function verify($token)
    {
        if (! is_string($token) || count($parts = explode('.', $token)) !== 3) {
            return null;
        }

        [$header, $data, $signature] = array_map(fn ($part) => (string) base64_decode(strtr($part, '-_', '+/')), $parts);
        $header = json_decode($header, true);
        $data = json_decode($data, true);
        $chain = $header['x5c'] ?? null;

        if (($header['alg'] ?? null) !== 'ES256' || ! is_array($data) || ! is_array($chain) || count($chain) !== 3
            || strlen($signature) !== 64 || count(array_filter($chain, 'is_string')) !== 3) {
            return null;
        }

        [$leaf, $issuer, $root] = array_map(
            fn ($text) => @openssl_x509_read("-----BEGIN CERTIFICATE-----\n".chunk_split($text, 64, "\n")."-----END CERTIFICATE-----\n"),
            $chain
        );

        if (! $leaf || ! $issuer || ! $root || openssl_x509_fingerprint($root, 'sha256') !== $this->root()
            || openssl_x509_verify($issuer, openssl_pkey_get_public($root)) !== 1
            || openssl_x509_verify($leaf, openssl_pkey_get_public($issuer)) !== 1
            || ! $this->isValid($leaf, static::LEAF_MARK, $data) || ! $this->isValid($issuer, static::ISSUER_MARK, $data)) {
            return null;
        }

        return openssl_verify("{$parts[0]}.{$parts[1]}", $this->der($signature), $leaf, OPENSSL_ALGO_SHA256) === 1 ? $data : null;
    }

    protected function root()
    {
        return static::ROOT;
    }

    /**
     * The certificate has to be valid when Apple has signed it.
     */
    protected function isValid($certificate, $mark, array $data)
    {
        $details = openssl_x509_parse($certificate);
        $time = (int) (($data['signedDate'] ?? 0) / 1000);

        return isset($details['extensions'][$mark]) && $details['validFrom_time_t'] <= $time && $details['validTo_time_t'] >= $time;
    }

    /**
     * Convert the signature from two plain numbers to DER.
     */
    protected function der($signature)
    {
        $numbers = implode('', array_map(function ($number) {
            $number = ltrim($number, "\0");
            $number = $number === '' || ord($number[0]) > 127 ? "\0{$number}" : $number;

            return "\x02".chr(strlen($number)).$number;
        }, str_split($signature, 32)));

        return "\x30".chr(strlen($numbers)).$numbers;
    }
}
