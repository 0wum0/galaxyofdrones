<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends the messages to our app on iPhone and iPad. A browser on these devices
 * uses the normal way of WebPush.
 */
class ApplePush
{
    const PATTERN = '#^https://api\.(?:sandbox\.)?push\.apple\.com/3/device/[0-9a-f]{64,200}$#D';

    /**
     * Apple wants a new token at least every hour, but not too often.
     */
    const TOKEN_TIME = 2400;

    /**
     * Is it the address of our app?
     *
     * @return bool
     */
    public static function isAddress($endpoint)
    {
        return is_string($endpoint) && (bool) preg_match(static::PATTERN, $endpoint);
    }

    /**
     * Send the message.
     *
     * @param string $payload the message for a browser
     *
     * @return int the status of the answer, zero without an answer
     */
    public function send($endpoint, $payload, $isUrgent = false, $ttl = 86400, $topic = null)
    {
        $message = json_decode($payload, true);

        return $this->post($endpoint, [
            'aps' => [
                'alert' => ['title' => $message['title'], 'body' => $message['text']],
                'sound' => 'default',
                'thread-id' => $message['tag'],
                // The app puts the picture into it.
                'mutable-content' => 1,
            ],
            'image' => $message['image'],
        ], array_filter([
            'apns-priority' => $isUrgent ? '10' : '5',
            'apns-expiration' => (string) (time() + $ttl),
            'apns-collapse-id' => $topic,
        ]));
    }

    /**
     * Check the key with an address which does not exist.
     *
     * @return string|null the problem
     */
    public function problem($team, $keyId, $key)
    {
        if (! static::pem($key)) {
            return 'Das ist nicht der ganze Inhalt der .p8-Datei.';
        }

        config(['game.apple.team' => $team, 'game.apple.push_key_id' => $keyId, 'game.apple.push_key' => $key]);

        return $this->post('https://api.push.apple.com/3/device/'.str_repeat('0', 64), ['aps' => ['alert' => 'Test']]) === 503
            ? 'Apple nimmt diesen Schlüssel nicht an. Prüfe Team-ID und Schlüssel-ID.' : null;
    }

    protected function post($endpoint, array $data, array $headers = [])
    {
        $token = $this->token();

        // The device can not help it, so the message waits.
        if (! $token || ! static::isAddress($endpoint)) {
            return 503;
        }

        try {
            $response = Http::connectTimeout(3)->timeout(8)->withoutRedirecting()
                ->withOptions(['version' => 2.0])
                ->withHeaders($headers + [
                    'Authorization' => "bearer {$token}",
                    'apns-topic' => config('game.apple.bundle'),
                    'apns-push-type' => 'alert',
                ])
                ->withBody(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'application/json')
                ->post($endpoint);
        } catch (Throwable $e) {
            // The address is a secret, so the error is not written to the log.
            return 0;
        }

        // Apple uses other numbers than the push services of the browsers.
        return match (true) {
            in_array($response->json('reason'), ['BadDeviceToken', 'DeviceTokenNotForTopic', 'Unregistered', 'ExpiredToken'], true) => 410,
            $response->status() === 403 => 503,
            default => $response->status(),
        };
    }

    /**
     * A form can lose the line breaks of the key.
     *
     * @return string|null
     */
    protected static function pem($key)
    {
        $text = preg_replace('/-----[^-]+-----|\s/', '', (string) $key);
        $pem = "-----BEGIN PRIVATE KEY-----\n".chunk_split($text, 64, "\n")."-----END PRIVATE KEY-----\n";

        return $text && @openssl_pkey_get_private($pem) ? $pem : null;
    }

    /**
     * Prove that the message comes from our team.
     *
     * @return string|null
     */
    protected function token()
    {
        $team = config('game.apple.team');
        $keyId = config('game.apple.push_key_id');
        $key = static::pem(config('game.apple.push_key'));

        if (! $team || ! $keyId || ! $key) {
            return null;
        }

        return Cache::remember('apple-push-'.sha1($team.$keyId.$key), static::TOKEN_TIME, function () use ($team, $keyId, $key) {
            $text = WebPush::encode(json_encode(['alg' => 'ES256', 'kid' => $keyId])).'.'
                .WebPush::encode(json_encode(['iss' => $team, 'iat' => time()]));

            return openssl_sign($text, $signature, $key, OPENSSL_ALGO_SHA256)
                ? $text.'.'.WebPush::encode(WebPush::rawSignature($signature)) : null;
        });
    }
}
