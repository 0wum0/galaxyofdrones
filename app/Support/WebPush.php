<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Sends encrypted messages to the push services of the browsers (RFC 8030,
 * 8188, 8291 and 8292). It only needs openssl, so nothing has to be installed.
 */
class WebPush
{
    /**
     * The address comes from the browser of the player, so only the known push
     * services are called and never a server of the own network.
     */
    const PATTERN = '#^https://(?:fcm\.googleapis\.com|jmt17\.google\.com|(?:[a-z0-9-]+\.)*push\.services\.mozilla\.com|(?:[a-z0-9-]+\.)+notify\.windows\.com|(?:[a-z0-9-]+\.)*push\.apple\.com)/[\x21-\x7E]+$#D';

    /**
     * The start of a public key of the curve P-256 in the format DER.
     */
    const PUBLIC_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    const RECORD_SIZE = 4096;

    protected ?array $keys = null;

    /**
     * Get the public key of the game for the browser.
     *
     * @return string
     */
    public function publicKey()
    {
        return $this->keys()['public'];
    }

    /**
     * Send the message.
     *
     * @return int the status of the answer, zero without an answer
     */
    public function send($endpoint, $publicKey, $authToken, $payload, $isUrgent = false, $ttl = 86400, $topic = null)
    {
        if (! preg_match(static::PATTERN, $endpoint)) {
            return 410;
        }

        $body = $this->encrypt($payload, static::decode($publicKey), static::decode($authToken));

        if ($body === null) {
            return 410;
        }

        $headers = [
            'Authorization' => $this->authorization($endpoint),
            'Content-Encoding' => 'aes128gcm',
            'TTL' => (string) $ttl,
            'Urgency' => $isUrgent ? 'high' : 'normal',
        ] + ($topic ? ['Topic' => $topic] : []);

        try {
            return Http::connectTimeout(3)->timeout(6)->withoutRedirecting()
                ->withHeaders($headers)
                ->withBody($body, 'application/octet-stream')
                ->post($endpoint)
                ->status();
        } catch (Throwable $e) {
            // The address is a secret, so the error is not written to the log.
            return 0;
        }
    }

    /**
     * Encrypt the message for one device.
     *
     * @return string|null null if the key of the device is wrong
     */
    public function encrypt($payload, $devicePublic, $auth, $private = null, $salt = null)
    {
        $device = strlen($devicePublic) === 65 && $devicePublic[0] === "\x04" && strlen($auth) === 16
            ? openssl_pkey_get_public(static::pem('PUBLIC KEY', hex2bin(static::PUBLIC_PREFIX).$devicePublic))
            : false;

        if (! $device) {
            return null;
        }

        $key = $private ? openssl_pkey_get_private($private) : static::createKey();
        $public = static::point($key);
        $secret = openssl_pkey_derive($device, $key, 32);

        if ($secret === false) {
            return null;
        }

        $salt ??= random_bytes(16);
        $material = hash_hkdf('sha256', $secret, 32, "WebPush: info\0{$devicePublic}{$public}", $auth);

        $encrypted = openssl_encrypt(
            "{$payload}\x02",
            'aes-128-gcm',
            hash_hkdf('sha256', $material, 16, "Content-Encoding: aes128gcm\0", $salt),
            OPENSSL_RAW_DATA,
            hash_hkdf('sha256', $material, 12, "Content-Encoding: nonce\0", $salt),
            $tag
        );

        return $salt.pack('N', static::RECORD_SIZE).chr(65).$public.$encrypted.$tag;
    }

    /**
     * Prove that the message comes from this game.
     *
     * @return string
     */
    protected function authorization($endpoint)
    {
        $token = static::encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'.static::encode(json_encode([
            'aud' => 'https://'.parse_url($endpoint, PHP_URL_HOST),
            'exp' => time() + 43200,
            'sub' => rtrim(config('app.url'), '/'),
        ], JSON_UNESCAPED_SLASHES));

        openssl_sign($token, $signature, $this->keys()['private'], OPENSSL_ALGO_SHA256);

        return "vapid t={$token}.".static::encode(static::rawSignature($signature)).", k={$this->publicKey()}";
    }

    /**
     * Get the keys of the game. They are created once, because every device is
     * bound to them.
     *
     * @return array
     */
    protected function keys()
    {
        return $this->keys ??= $this->read() ?? $this->create();
    }

    /**
     * @return array|null
     */
    protected function read()
    {
        $data = json_decode((string) @file_get_contents(config('game.push.key_file')), true);

        try {
            return $data ? ['public' => $data['public'], 'private' => Crypt::decryptString($data['private'])] : null;
        } catch (Throwable $e) {
            // The key of the game has changed.
            return null;
        }
    }

    /**
     * @return array
     */
    protected function create()
    {
        $file = config('game.push.key_file');
        $lock = fopen("{$file}.lock", 'c');

        if (! $lock || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException('The keys for the push messages can not be saved.');
        }

        try {
            // Another request was faster.
            if ($keys = $this->read()) {
                return $keys;
            }

            $key = static::createKey();
            openssl_pkey_export($key, $private);
            $keys = ['public' => static::encode(static::point($key)), 'private' => $private];

            $isSaved = file_put_contents("{$file}.tmp", json_encode([
                'public' => $keys['public'],
                'private' => Crypt::encryptString($private),
            ]));

            if (! $isSaved || ! chmod("{$file}.tmp", 0600) || ! rename("{$file}.tmp", $file)) {
                throw new RuntimeException('The keys for the push messages can not be saved.');
            }

            return $keys;
        } finally {
            fclose($lock);
        }
    }

    protected static function createKey()
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);

        if (! $key) {
            throw new RuntimeException('The server can not create a key for push messages.');
        }

        return $key;
    }

    /**
     * Get the public key as the point of the curve.
     *
     * @return string
     */
    protected static function point($key)
    {
        $details = openssl_pkey_get_details($key)['ec'];

        return "\x04".str_pad($details['x'], 32, "\0", STR_PAD_LEFT).str_pad($details['y'], 32, "\0", STR_PAD_LEFT);
    }

    /**
     * Convert the signature from DER to the two plain numbers.
     *
     * @return string
     */
    protected static function rawSignature($der)
    {
        $result = '';
        $offset = 2;

        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $number = ltrim(substr($der, $offset + 2, $length), "\0");
            $result .= str_pad($number, 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $length;
        }

        return $result;
    }

    protected static function pem($name, $der)
    {
        return "-----BEGIN {$name}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$name}-----\n";
    }

    public static function encode($value)
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    public static function decode($value)
    {
        return (string) base64_decode(strtr($value, '-_', '+/'));
    }
}
