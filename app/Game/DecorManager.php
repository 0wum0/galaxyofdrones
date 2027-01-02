<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Models\Planet;
use App\Models\Skin;
use App\Models\User;
use App\Support\Universe;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Monuments, lights and flags for the planets. Everybody who looks at the
 * planet sees them, but they never make anybody stronger. What was bought once
 * can stand on all planets of the player.
 */
class DecorManager
{
    const ENERGY = 'energy';

    const SOLARION = 'solarion';

    /**
     * The currency and the price, nothing is free. The order of the monuments
     * and the flags is the one in their image.
     */
    const ITEMS = [
        'monument' => [
            'statue' => null,
            'obelisk' => [self::SOLARION, 4],
            'fountain' => [self::ENERGY, 100000],
            'guardian' => [self::SOLARION, 12],
            'crystal' => [self::SOLARION, 8],
            'globe' => [self::ENERGY, 1000000],
            'phoenix' => [self::SOLARION, 20],
            'dragon' => [self::SOLARION, 25],
            'portal' => [self::SOLARION, 18],
            'singularity' => [self::SOLARION, 30],
            'orrery' => [self::ENERGY, 5000000],
        ],
        'light' => [
            'garland' => null,
            'neon' => [self::SOLARION, 4],
            'firefly' => [self::ENERGY, 150000],
            'beam' => [self::SOLARION, 6],
            'firework' => [self::SOLARION, 10],
            'crystal' => [self::ENERGY, 1500000],
        ],
        'flag' => [
            'star' => null,
            'sun' => [self::ENERGY, 500000],
            'skull' => [self::SOLARION, 3],
            'rocket' => [self::ENERGY, 50000],
            'dragon' => [self::SOLARION, 6],
            'crown' => [self::SOLARION, 10],
        ],
    ];

    /**
     * They are bigger than the others and move.
     */
    const EPIC = ['phoenix', 'dragon', 'portal', 'singularity', 'orrery'];

    /**
     * Every world has its own monument. It stands there for free as long as
     * the player does not choose another one.
     */
    const WORLD = 'world-';

    /**
     * The things of the team. They stand on the planets of its members by
     * themselves and nobody can buy them. Their images are not in the apps.
     */
    const TEAM = 'team-';

    /**
     * A member of the team has put the own thing away.
     */
    const NOTHING = 'none';

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return (bool) config('game.decor.is_enabled');
    }

    /**
     * Get what stands on the planet.
     *
     * @return array|null the types by slot, a planet of a player always has a monument
     */
    public static function of(?Planet $planet)
    {
        if (! static::isEnabled() || ! $planet?->user_id) {
            return null;
        }

        $decor = (array) $planet->decor;
        $team = static::team($planet->user);

        return array_filter($decor, fn ($type, $slot) => array_key_exists((string) $type, static::ITEMS[$slot] ?? []), ARRAY_FILTER_USE_BOTH)
            + ($team ? array_diff_key(array_fill_keys(array_keys(static::ITEMS), $team), array_filter($decor, fn ($type) => $type === static::NOTHING)) : [])
            + ['monument' => static::WORLD.$planet->resource_id];
    }

    /**
     * Get the thing which belongs to the rank of the player.
     *
     * @return string|null
     */
    public static function team(?User $user)
    {
        $rank = $user?->teamRank();

        return $rank ? static::TEAM.$rank : null;
    }

    /**
     * @return array|null
     */
    public function state(User $user, Planet $planet)
    {
        if (! static::isEnabled()) {
            return null;
        }

        $chosen = static::of($planet) ?: [];

        $world = static::WORLD.$planet->resource_id;

        return Universe::inMain(function () use ($user, $chosen, $world) {
            $user = User::findOrFail($user->id);
            $bought = Skin::where('user_id', $user->id)->get()->groupBy('slot')->map->pluck('type');
            $slots = [
                'monument' => [[
                    'type' => $world,
                    'name' => trans("messages.decor.names.monument.{$world}"),
                    'is_owned' => true,
                    'is_active' => $chosen['monument'] === $world,
                    'is_epic' => false,
                    'currency' => null,
                    'price' => null,
                ]],
                'light' => [],
                'flag' => [],
            ];

            foreach (static::ITEMS as $slot => $items) {
                if ($team = static::team($user)) {
                    array_unshift($slots[$slot], [
                        'type' => $team,
                        'name' => trans("messages.decor.names.{$slot}.{$team}"),
                        'is_owned' => true,
                        'is_active' => ($chosen[$slot] ?? null) === $team,
                        'is_epic' => true,
                        'currency' => null,
                        'price' => null,
                    ]);
                }

                foreach (array_keys($items) as $type) {
                    $price = static::price($slot, $type);

                    $slots[$slot][] = [
                        'type' => $type,
                        'name' => trans("messages.decor.names.{$slot}.{$type}"),
                        'is_owned' => ! $price || (bool) $bought->get($slot)?->contains($type),
                        'is_active' => ($chosen[$slot] ?? null) === $type,
                        'is_epic' => $slot === 'monument' && in_array($type, static::EPIC, true),
                        'currency' => $price[0] ?? null,
                        'price' => $price[1] ?? null,
                    ];
                }
            }

            return [
                'chosen' => (object) $chosen,
                'slots' => $slots,
                // The things are paid in the main game, also during a season.
                'energy' => (int) $user->energy,
                'solarion' => (int) $user->solarion,
            ];
        });
    }

    /**
     * Put something on the planet or take it away.
     */
    public function choose(User $user, Planet $planet, $slot, $type = null)
    {
        // The monument of the world is there if there is no other one.
        if ($slot === 'monument' && $type === static::WORLD.$planet->resource_id) {
            $type = null;
        }

        $isEmpty = $type === null;

        // The things of the team are there if there is nothing else.
        if ($team = static::team($user)) {
            $type = $type === $team ? null : $type;

            if ($isEmpty) {
                $this->check($slot, null);
                $this->put($user, $planet, $slot, static::NOTHING);

                return;
            }
        }

        $this->check($slot, $type);

        abort_if($type && static::price($slot, $type) && ! $this->owns($user, $slot, $type), 403);

        $this->put($user, $planet, $slot, $type);
    }

    /**
     * Buy something and put it on the planet.
     *
     * @param int $price the price which the player has seen
     */
    public function buy(User $user, Planet $planet, $slot, $type, $price)
    {
        $this->check($slot, $type);

        [$currency, $current] = static::price($slot, $type) ?: abort(404);

        abort_unless($current === (int) $price, 409);

        $isNew = Universe::inMain(fn () => DB::transaction(function () use ($user, $slot, $type, $currency, $price) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            // Two fast taps only pay once.
            if ($this->owns($user, $slot, $type)) {
                return false;
            }

            if ($currency === static::SOLARION ? ! $user->hasSolarion($price) : ! $user->hasEnergy($price)) {
                throw new HttpException(402);
            }

            $currency === static::SOLARION ? $user->decrementSolarion($price) : $user->decrementEnergy($price);

            Skin::create([
                'user_id' => $user->id, 'slot' => $slot, 'type' => $type, 'solarion' => $currency === static::SOLARION ? $price : 0,
            ]);

            return true;
        }, 3));

        $this->put($user, $planet, $slot, $type);

        if ($isNew && $slot === 'monument') {
            app(NewsManager::class)->monument($planet, $type);
        }
    }

    /**
     * @return array|null the currency and the price
     */
    protected static function price($slot, $type)
    {
        $price = static::ITEMS[$slot][$type];

        return $price ? [$price[0], max(1, (int) round($price[1] * config('game.decor.price_factor')))] : null;
    }

    protected function check($slot, $type)
    {
        abort_unless(static::isEnabled() && isset(static::ITEMS[$slot]) && ($type === null || array_key_exists($type, static::ITEMS[$slot])), 404);
    }

    protected function owns(User $user, $slot, $type)
    {
        return Universe::inMain(fn () => Skin::where(['user_id' => $user->id, 'slot' => $slot, 'type' => $type])->exists());
    }

    protected function put(User $user, Planet $planet, $slot, $type)
    {
        DB::transaction(function () use ($user, $planet, $slot, $type) {
            $planet = Planet::whereKey($planet->id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            // Nobody has to calculate the planet again because of a flag.
            $planet->forceFill(['decor' => array_filter([$slot => $type] + (array) $planet->decor) ?: null])->saveQuietly();
        }, 3);

        event(new PlanetUpdated($planet->id));
    }
}
