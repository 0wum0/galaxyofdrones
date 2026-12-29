<?php

namespace App\Support;

/**
 * The codes of the authenticator apps (RFC 6238): six digits, new every 30
 * seconds. Everything is calculated here, no other service is involved.
 */
class Totp
{
    const PERIOD = 30;

    const DIGITS = 6;

    const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Get a new secret with 160 bits.
     *
     * @return string
     */
    public static function secret()
    {
        $secret = '';

        foreach (range(1, 32) as $ignored) {
            $secret .= static::ALPHABET[random_int(0, 31)];
        }

        return $secret;
    }

    /**
     * @return string
     */
    public static function code($secret, $step)
    {
        $hash = hash_hmac('sha1', pack('J', $step), static::decode($secret), true);
        $offset = ord($hash[19]) & 15;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad($number % 10 ** static::DIGITS, static::DIGITS, '0', STR_PAD_LEFT);
    }

    /**
     * Find the step of the code. The clock of the phone may be a bit wrong, and
     * no code works twice.
     *
     * @return int|null
     */
    public static function verify($secret, $code, $time, $lastStep = null)
    {
        $current = intdiv($time, static::PERIOD);

        foreach ([$current, $current - 1, $current + 1] as $step) {
            if ($step > (int) $lastStep && hash_equals(static::code($secret, $step), (string) $code)) {
                return $step;
            }
        }

        return null;
    }

    /**
     * Get the address for the QR code.
     *
     * @return string
     */
    public static function url($secret, $account, $issuer)
    {
        // A colon divides the names.
        $issuer = str_replace(':', ' ', $issuer);

        return 'otpauth://totp/'.rawurlencode($issuer).':'.rawurlencode($account)
            .'?secret='.$secret.'&issuer='.rawurlencode($issuer);
    }

    protected static function decode($secret)
    {
        $bits = '';

        foreach (str_split($secret) as $character) {
            $bits .= str_pad(decbin(strpos(static::ALPHABET, $character)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn ($byte) => chr(bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    }
}
