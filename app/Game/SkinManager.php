<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Skin;
use App\Models\User;
use App\Models\UserAchievement;
use App\Support\Universe;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Another look for the drones, the planets and the card of the player. A skin
 * never makes anybody stronger. Some are the reward of an achievement, the
 * others cost Solarion or belong to the galaxy pass.
 */
class SkinManager
{
    const DRONE = 'drone';

    const PLANET = 'planet';

    const CARD = 'card';

    const FRAME = 'frame';

    const TITLE = 'title';

    /**
     * This look is only in the galaxy pass.
     */
    const PASS = 'pass';

    /**
     * The price in Solarion or the achievement with its tier.
     */
    const SKINS = [
        self::DRONE => [
            'ember' => ['battle', 1],
            'ice' => ['login', 1],
            'toxic' => 5,
            'violet' => 5,
            'neon' => 8,
            'gold' => 15,
            'magma' => self::PASS,
            'phoenix' => self::PASS,
            'mist' => self::PASS,
            'abyss' => self::PASS,
        ],
        self::PLANET => [
            'aurora' => ['expedition', 1],
            'stars' => ['planet', 1],
            'shield' => 5,
            'ring' => 8,
            'plasma' => 10,
            'sparks' => self::PASS,
            'corona' => self::PASS,
            'pearls' => self::PASS,
            'tide' => self::PASS,
        ],
        self::CARD => [
            'nebula' => ['level', 1],
            'forge' => ['boss', 1],
            'ice' => 5,
            'city' => 8,
            'dragon' => 12,
            'gold' => 15,
            'volcano' => self::PASS,
            'phoenix' => self::PASS,
            'reef' => self::PASS,
            'leviathan' => self::PASS,
        ],
        self::FRAME => [
            'neon' => 6,
            'gold' => 12,
            'copper' => self::PASS,
            'flame' => self::PASS,
            'solar' => self::PASS,
            'steel' => self::PASS,
            'wave' => self::PASS,
            'vortex' => self::PASS,
        ],
        self::TITLE => [
            'spark' => self::PASS,
            'firebird' => self::PASS,
            'sunlord' => self::PASS,
            'drifter' => self::PASS,
            'diver' => self::PASS,
            'leviathan' => self::PASS,
        ],
    ];

    /**
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.skin.is_enabled');
    }

    /**
     * Get the chosen skin of a player for the other players.
     *
     * @return string|null
     */
    public static function chosen(?User $user, $slot)
    {
        $type = $slot === static::TITLE ? substr((string) $user?->title, 5) : ($user?->skins[$slot] ?? null);
        $type = config('game.skin.is_enabled') ? $type : null;

        return isset(static::SKINS[$slot][$type]) ? $type : null;
    }

    /**
     * Get all skins.
     *
     * @return array
     */
    public function state(User $user)
    {
        return Universe::inMain(function () use ($user) {
            $user = User::findOrFail($user->id);
            $bought = Skin::where('user_id', $user->id)->get()->groupBy('slot')->map->pluck('type');
            $tiers = UserAchievement::where('user_id', $user->id)->pluck('tier', 'type');
            $slots = [];

            foreach (static::SKINS as $slot => $skins) {
                foreach (array_keys($skins) as $type) {
                    $achievement = is_array($skins[$type]) ? $skins[$type] : null;

                    $slots[$slot][] = [
                        'slot' => $slot,
                        'type' => $type,
                        'name' => trans("messages.skin.names.{$slot}.{$type}"),
                        'image' => $slot === static::CARD ? NewsManager::image("card-{$type}") : null,
                        'is_owned' => $achievement
                            ? $tiers->get($achievement[0], 0) >= $achievement[1]
                            : (bool) $bought->get($slot)?->contains($type),
                        'is_active' => static::chosen($user, $slot) === $type,
                        'price' => is_int($skins[$type]) ? static::price($skins[$type]) : null,
                        'is_pass' => $skins[$type] === static::PASS,
                        'achievement' => $achievement ? trans("messages.achievement.types.{$achievement[0]}.name") : null,
                    ];
                }
            }

            return ['solarion' => (int) $user->solarion, 'slots' => $slots];
        });
    }

    /**
     * Choose a skin or take it off.
     */
    public function choose(User $user, $slot, $type = null)
    {
        $this->check($slot, $type);

        abort_if($type && ! $this->find($user, $slot, $type)['is_owned'], 403);

        Universe::inMain(fn () => DB::transaction(function () use ($user, $slot, $type) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $this->wear($user, $slot, $type);
        }, 3));

        $this->show($user, $slot, $type);
    }

    /**
     * Buy a skin for Solarion and wear it.
     *
     * @param int $price the price which the player has seen
     */
    public function buy(User $user, $slot, $type, $price)
    {
        $this->check($slot, $type);

        $base = static::SKINS[$slot][$type] ?? null;

        abort_unless(is_int($base), 404);
        abort_unless(static::price($base) === (int) $price, 409);

        Universe::inMain(fn () => DB::transaction(function () use ($user, $slot, $type, $price) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            // Two fast taps only pay once.
            if (! Skin::where(['user_id' => $user->id, 'slot' => $slot, 'type' => $type])->exists()) {
                if (! $user->hasSolarion($price)) {
                    throw new HttpException(402);
                }

                $user->decrementSolarion($price);
                Skin::create(['user_id' => $user->id, 'slot' => $slot, 'type' => $type, 'solarion' => $price]);
            }

            $this->wear($user, $slot, $type);
        }, 3));

        $this->show($user, $slot, $type);
    }

    /**
     * @return int
     */
    protected static function price($base)
    {
        return max(1, (int) round($base * config('game.skin.price_factor')));
    }

    protected function check($slot, $type)
    {
        abort_unless($this->isEnabled() && isset(static::SKINS[$slot]) && ($type === null || isset(static::SKINS[$slot][$type])), 404);
    }

    protected function find(User $user, $slot, $type)
    {
        return collect($this->state($user)['slots'][$slot])->firstWhere('type', $type);
    }

    protected function wear(User $user, $slot, $type)
    {
        // The title is shared with the achievements.
        if ($slot === static::TITLE) {
            if ($type || str_starts_with((string) $user->title, 'pass-')) {
                $user->update(['title' => $type ? "pass-{$type}" : null]);
            }

            return;
        }

        $user->update(['skins' => array_filter([$slot => $type] + (array) $user->skins) ?: null]);
    }

    /**
     * The season gets it at once, not only with its next update.
     */
    protected function show(User $user, $slot, $type)
    {
        if (Universe::isSeason()) {
            $this->wear($user, $slot, $type);
        }

        event(new UserUpdated($user->id));
    }
}
