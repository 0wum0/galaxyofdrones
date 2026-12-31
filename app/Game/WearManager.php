<?php

namespace App\Game;

use App\Models\User;
use App\Models\Wearable;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The smartwatches: the watch shows a code, the player types it in the game,
 * and the watch gets its own key. Nobody has to type a password on a watch.
 */
class WearManager
{
    /**
     * Without the characters which look the same.
     */
    const CHARACTERS = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    const CODE_LENGTH = 6;
    const CODE_SECONDS = 600;
    const MAX_DEVICES = 5;

    /**
     * How often the last use is written down.
     */
    const USED_SECONDS = 600;

    /**
     * Get a new code for a watch. Only the watch knows the secret.
     *
     * @return array
     */
    public function code($name)
    {
        $secret = Str::random(40);

        do {
            $code = collect(range(1, static::CODE_LENGTH))
                ->map(fn () => static::CHARACTERS[random_int(0, strlen(static::CHARACTERS) - 1)])
                ->implode('');
        } while (! Cache::add($this->key($code), [
            'secret' => hash('sha256', $secret), 'name' => $name, 'user_id' => null,
        ], static::CODE_SECONDS));

        return ['code' => $code, 'secret' => $secret, 'seconds' => static::CODE_SECONDS];
    }

    /**
     * Find out which watch shows the code.
     *
     * @return string
     */
    public function find($code)
    {
        $watch = Cache::get($this->key($code));

        return $watch && ! $watch['user_id'] ? $watch['name'] : $this->fail('unknown');
    }

    /**
     * The player allows the watch.
     */
    public function pair(User $user, $code)
    {
        Cache::lock("{$this->key($code)}-lock", 10)->block(5, function () use ($user, $code) {
            $this->find($code);

            Cache::put(
                $this->key($code), ['user_id' => $user->id] + Cache::get($this->key($code)), static::CODE_SECONDS
            );
        });
    }

    /**
     * Give the watch its key, exactly once.
     *
     * @return string|null
     */
    public function token($code, $secret)
    {
        return Cache::lock("{$this->key($code)}-lock", 10)->block(5, function () use ($code, $secret) {
            $watch = Cache::get($this->key($code));

            if (! $watch || ! hash_equals($watch['secret'], hash('sha256', $secret))) {
                abort(410);
            }

            if (! $watch['user_id']) {
                return null;
            }

            Cache::forget($this->key($code));
            $token = Str::random(60);

            DB::transaction(function () use ($watch, $token) {
                $user = User::whereKey($watch['user_id'])->lockForUpdate()->firstOrFail();

                $this->devices($user)->slice(static::MAX_DEVICES - 1)->each->delete();

                Wearable::create([
                    'user_id' => $user->id,
                    'name' => $watch['name'],
                    'token_hash' => hash('sha256', $token),
                    'last_used_at' => Carbon::now(),
                ]);
            });

            return $token;
        });
    }

    /**
     * Get the watch which belongs to the key.
     *
     * @return Wearable|null
     */
    public function authenticate($token)
    {
        $wearable = Wearable::with('user')->where('token_hash', hash('sha256', $token))->first();

        if (! $wearable?->user?->is_enabled) {
            return null;
        }

        if (! $wearable->last_used_at || $wearable->last_used_at->lt(Carbon::now()->subSeconds(static::USED_SECONDS))) {
            $wearable->update(['last_used_at' => Carbon::now()]);
        }

        return $wearable;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection|Wearable[]
     */
    public function devices(User $user)
    {
        return Wearable::where('user_id', $user->id)->orderByDesc('last_used_at')->orderByDesc('id')->get();
    }

    /**
     * @return array
     */
    public function state(User $user)
    {
        return ['devices' => $this->devices($user)->map(fn (Wearable $wearable) => [
            'id' => $wearable->id,
            'name' => $wearable->name,
            'last_used_at' => $wearable->last_used_at?->toDateTimeString(),
        ])];
    }

    /**
     * Disconnect all watches, for example after a new password.
     */
    public function forget(User $user)
    {
        Universe::inMain(fn () => $this->devices($user)->each->delete());
    }

    protected function key($code)
    {
        return 'wear-code-'.strtoupper((string) $code);
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['code' => trans("messages.wear.{$message}")]);
    }
}
