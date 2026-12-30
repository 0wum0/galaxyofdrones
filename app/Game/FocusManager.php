<?php

namespace App\Game;

use App\Models\Planet;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Every planet can get one focus, so it is better at one thing than all others.
 */
class FocusManager
{
    const FORTRESS = 'fortress';

    const TRADE = 'trade';

    const RESEARCH = 'research';

    /**
     * The icons of the types.
     */
    const TYPES = [
        self::FORTRESS => 'fa-shield-alt',
        self::TRADE => 'fa-dolly',
        self::RESEARCH => 'fa-flask',
    ];

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return (bool) config('game.focus.is_enabled');
    }

    /**
     * Get the focus which works right now.
     *
     * @return string|null
     */
    public static function of(?Planet $planet)
    {
        return static::isEnabled() && $planet?->user_id && isset(static::TYPES[$planet->focus]) ? $planet->focus : null;
    }

    /**
     * Get what the other players see.
     *
     * @return array|null
     */
    public static function badge(?Planet $planet)
    {
        $type = static::of($planet);

        return $type ? [
            'type' => $type,
            'icon' => static::TYPES[$type],
            'name' => trans("messages.focus.types.{$type}.name"),
            'image' => NewsManager::image("focus-{$type}"),
        ] : null;
    }

    /**
     * Get the values of the texts.
     *
     * @return array
     */
    public static function values()
    {
        return collect(config('game.focus'))->except('is_enabled')->all();
    }

    /**
     * @return array|null
     */
    public function state(User $user, Planet $planet)
    {
        if (! static::isEnabled()) {
            return null;
        }

        $changesAt = $this->changesAt($planet);

        return [
            'type' => static::of($planet),
            'cost' => $this->cost($user, $planet),
            'energy' => (int) $user->energy,
            'remaining' => $changesAt ? (int) ceil(Carbon::now()->diffInSeconds($changesAt)) : 0,
            'types' => collect(static::TYPES)->map(fn ($icon, $type) => [
                'type' => $type,
                'icon' => $icon,
                'name' => trans("messages.focus.types.{$type}.name"),
                'image' => NewsManager::image("focus-{$type}"),
                'effects' => array_map(
                    fn ($text) => strtr($text, collect(static::values())->mapWithKeys(fn ($value, $key) => [":{$key}" => $value])->all()),
                    trans("messages.focus.types.{$type}.effects")
                ),
            ])->values()->all(),
        ];
    }

    /**
     * Every further planet costs more.
     *
     * @return int
     */
    public function cost(User $user, Planet $planet)
    {
        $others = Planet::where('user_id', $user->id)->whereKeyNot($planet->id)->whereNotNull('focus')->count();

        return (int) config('game.focus.cost') * ($others + 1);
    }

    /**
     * Choose the focus of the planet.
     *
     * @param int $cost the price which the player has seen
     */
    public function choose(User $user, Planet $planet, $type, $cost)
    {
        abort_unless(static::isEnabled() && isset(static::TYPES[$type]), 404);

        DB::transaction(function () use ($user, $planet, $type, $cost) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $planet = Planet::whereKey($planet->id)->where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            // A second fast tap does not cost anything.
            if ($planet->focus === $type) {
                return;
            }

            abort_unless($this->cost($user, $planet) === (int) $cost, 409);

            if ($this->changesAt($planet) || ! $user->hasEnergy($cost)) {
                throw new BadRequestHttpException();
            }

            $user->decrementEnergy($cost);

            // Otherwise the new values would work for the time before.
            $planet->setRelation('user', $user)->update(['focus' => $type, 'focus_at' => Carbon::now()]);

            app(StateManager::class)->syncPlanet($planet->fresh());
            app(NewsManager::class)->focus($planet, $type);
        }, 3);
    }

    /**
     * Make the planet better.
     *
     * @return array
     */
    public function apply(Planet $planet, array $attributes)
    {
        $type = static::of($planet);

        if ($type === static::FORTRESS && array_key_exists('defense_bonus', $attributes)) {
            $attributes['defense_bonus'] = (1 + $attributes['defense_bonus']) * (1 + config('game.focus.defense') / 100) - 1;
        }

        $rates = match ($type) {
            static::TRADE => ['capacity' => 'storage', 'mining_rate' => 'mining'],
            static::RESEARCH => ['production_rate' => 'energy'],
            default => [],
        };

        foreach ($rates as $name => $value) {
            if (! empty($attributes[$name])) {
                $attributes[$name] = (int) round($attributes[$name] * (1 + config("game.focus.{$value}") / 100));
            }
        }

        return $attributes;
    }

    /**
     * How much faster is the freight from this planet?
     *
     * @return float
     */
    public static function tradeBonus(?Planet $planet)
    {
        return static::of($planet) === static::TRADE ? config('game.focus.trade_time') / 100 : 0;
    }

    /**
     * Get the share of the research time which is left.
     *
     * @return float
     */
    public function researchFactor(User $user)
    {
        if (! static::isEnabled()) {
            return 1;
        }

        $count = Planet::where('user_id', $user->id)->where('focus', static::RESEARCH)->count();

        return 1 - min(config('game.focus.research_limit'), $count * config('game.focus.research')) / 100;
    }

    /**
     * When can the focus be changed again?
     *
     * @return Carbon|null
     */
    protected function changesAt(Planet $planet)
    {
        $date = $planet->focus && $planet->focus_at ? $planet->focus_at->copy()->addDays((int) config('game.focus.days')) : null;

        return $date?->isFuture() ? $date : null;
    }
}
