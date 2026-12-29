<?php

namespace App\Game;

use App\Models\User;
use App\Support\Totp;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The second code for the login. It belongs to the account, so it is always
 * read from the main game.
 */
class TwoFactorManager
{
    const CODE_COUNT = 8;

    /**
     * So many wrong codes are allowed within the time, in seconds.
     */
    const ATTEMPTS = 5;

    const LOCK = 900;

    /**
     * @return bool
     */
    public function isActive($userId)
    {
        return Universe::inMain(fn () => User::whereKey($userId)->whereNotNull('two_factor_at')->exists());
    }

    /**
     * Create a secret. It is not used before the player has shown that the app
     * works.
     *
     * @return array
     */
    public function prepare(User $user)
    {
        return Universe::inMain(function () use ($user) {
            $user = User::findOrFail($user->id);

            abort_if($user->two_factor_at, 409);

            $secret = Totp::secret();
            $user->forceFill(['two_factor_secret' => $secret, 'two_factor_codes' => null, 'two_factor_step' => null])->save();

            return ['secret' => $secret, 'url' => Totp::url($secret, $user->username, (string) setting('title'))];
        });
    }

    /**
     * Turn it on with the first code.
     *
     * @return array|null the codes for an emergency
     */
    public function activate(User $user, $code)
    {
        return $this->locked($user->id, function (User $user) use ($code) {
            if ($user->two_factor_at || ! $user->two_factor_secret || ! $this->check($user, $code)) {
                return null;
            }

            $user->forceFill(['two_factor_at' => Carbon::now()]);

            return $this->createCodes($user);
        });
    }

    /**
     * Replace the codes for an emergency.
     *
     * @return array|null
     */
    public function renew(User $user, $code)
    {
        return $this->locked($user->id, fn (User $user) => $user->two_factor_at && $this->check($user, $code)
            ? $this->createCodes($user)
            : null);
    }

    /**
     * Is it the right code? Every code only works once.
     *
     * @return bool
     */
    public function verify($userId, $code)
    {
        return (bool) $this->locked($userId, fn (User $user) => $user->two_factor_at && $this->check($user, $code));
    }

    /**
     * Turn it off.
     */
    public function disable($userId)
    {
        Universe::inMain(fn () => User::findOrFail($userId)->forceFill(static::emptyValues())->save());
        RateLimiter::clear($this->key($userId));
    }

    /**
     * @return array
     */
    public static function emptyValues()
    {
        return ['two_factor_at' => null, 'two_factor_secret' => null, 'two_factor_codes' => null, 'two_factor_step' => null];
    }

    /**
     * Get the minutes until the player can try it again.
     *
     * @return int
     */
    public function lockedMinutes($userId)
    {
        return RateLimiter::tooManyAttempts($this->key($userId), static::ATTEMPTS)
            ? max(1, (int) ceil(RateLimiter::availableIn($this->key($userId)) / 60))
            : 0;
    }

    /**
     * Two requests at the same time must not use the same code.
     */
    protected function locked($userId, callable $callback)
    {
        // Count first, so nobody can send many codes at once.
        if ($this->lockedMinutes($userId)) {
            return null;
        }

        RateLimiter::hit($this->key($userId), static::LOCK);

        $result = Universe::inMain(fn () => DB::transaction(function () use ($userId, $callback) {
            $user = User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $result = $callback($user);

            if ($result) {
                $user->save();
            }

            return $result;
        }));

        if ($result) {
            RateLimiter::clear($this->key($userId));
        }

        return $result;
    }

    protected function check(User $user, $code)
    {
        $code = Str::lower(preg_replace('/[\s-]+/', '', (string) $code));

        if (preg_match('/^\d{6}$/D', $code)) {
            $step = Totp::verify($user->two_factor_secret, $code, Carbon::now()->getTimestamp(), $user->two_factor_step);

            if ($step) {
                $user->forceFill(['two_factor_step' => $step]);
            }

            return (bool) $step;
        }

        $codes = $user->two_factor_codes ?? [];
        $index = array_search($this->hash($code), $codes, true);

        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $user->forceFill(['two_factor_codes' => array_values($codes)]);

        return true;
    }

    /**
     * The codes are only shown once.
     *
     * @return array
     */
    protected function createCodes(User $user)
    {
        $codes = [];

        while (count($codes) < static::CODE_COUNT) {
            // Without the characters which look alike.
            $codes[] = implode('-', str_split($this->random(10), 5));
        }

        $user->forceFill(['two_factor_codes' => array_map(fn ($code) => $this->hash(str_replace('-', '', $code)), $codes)]);

        return $codes;
    }

    protected function random($length)
    {
        $characters = 'abcdefghjkmnpqrstuvwxyz23456789';

        return implode('', array_map(fn () => $characters[random_int(0, strlen($characters) - 1)], range(1, $length)));
    }

    protected function hash($code)
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    protected function key($userId)
    {
        return "two-factor:{$userId}";
    }
}
