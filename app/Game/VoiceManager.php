<?php

namespace App\Game;

use App\Models\User;
use App\Support\Universe;
use Illuminate\Support\Facades\Cache;

/**
 * The sentences which the browser says. They are only interesting for a moment,
 * so they are kept in the cache and fetched with the next sync.
 */
class VoiceManager
{
    const BUILDING = 'building';
    const DRONES = 'drones';
    const ATTACK = 'attack';
    const MESSAGE = 'message';

    /**
     * The texts of the big moments come from the CelebrationManager.
     */
    const MOMENT = 'moment';

    const TYPES = [self::BUILDING, self::DRONES, self::ATTACK, self::MESSAGE, self::MOMENT];

    /**
     * Nobody wants to hear old news.
     */
    const LIFETIME = 90;

    const MAX_COUNT = 10;

    /**
     * Add a sentence.
     *
     * @param string $type one of the types
     * @param string $key the name of the text
     */
    public function say(?User $user, $type, $key, array $replace = [])
    {
        if (! $user || $user->is_bot) {
            return;
        }

        Cache::lock("{$this->key($user)}-lock", 5)->get(function () use ($user, $type, $key, $replace) {
            $items = Cache::get($this->key($user), []);

            $items[] = [
                'id' => max((int) (microtime(true) * 1000), (end($items)['id'] ?? 0) + 1),
                'type' => $type,
                'text' => trans("messages.voice.{$key}", $replace),
            ];

            Cache::put($this->key($user), array_slice($items, -static::MAX_COUNT), static::LIFETIME);
        });
    }

    /**
     * Get the current sentences.
     *
     * @return array
     */
    public function get(User $user)
    {
        $oldest = (microtime(true) - static::LIFETIME) * 1000;

        return array_values(array_filter(
            Cache::get($this->key($user), []), fn ($item) => $item['id'] >= $oldest
        ));
    }

    protected function key(User $user)
    {
        return 'voice-'.(Universe::isSeason() ? Universe::SEASON : Universe::MAIN)."-{$user->id}";
    }
}
