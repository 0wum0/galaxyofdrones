<?php

namespace App\Support;

use App\Contracts\Starmap\Generator;
use App\Contracts\Starmap\Renderer;
use App\Models\Planet;
use App\Models\Season;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The game has two galaxies: the main game and the season. The season uses the
 * same code and the same database, but its tables have a prefix. The state is
 * kept in the configuration, so it always belongs to one application.
 */
class Universe
{
    const MAIN = 'main';
    const SEASON = 'season';

    /**
     * Only the tables with this prefix are ever dropped.
     */
    const PREFIX = 'sx_';

    const HEADER = 'X-Universe';
    const COOKIE = 'universe';
    const ADMIN_COOKIE = 'admin_universe';

    /**
     * The players have the same number in both galaxies, the bots start here.
     */
    const FIRST_BOT_ID = 1000000;

    /**
     * The times which are divided by the speed of the season.
     */
    const TIMES = [
        'game.user.capital_change_cooldown',
        'game.movement.time_offset',
        'game.shield.expiration_time',
        'game.shield.start_expiration_time',
        'game.mission.expiration_time',
        'game.expedition.expiration_time',
        'game.bot.attack_cooldown',
        'game.event.interval',
        'game.event.duration',
        'game.enemy.pirate_interval',
        'game.enemy.pirate_lifetime',
        'game.enemy.boss_cooldown',
        'game.enemy.boss_lifetime',
        'game.market.lifetime',
        'game.contract.lifetime',
        'game.invasion.interval',
        'game.invasion.duration',
        'game.design.cooldown',
        'game.espionage.interval',
        'game.espionage.duration',
        'game.espionage.sweep_cooldown',
        'game.council.voting_time',
        'game.council.law_time',
        'game.discovery.wormhole_interval',
        'game.discovery.wreck_interval',
        'game.discovery.wreck_lifetime',
        'game.megastructure.protection',
        'game.moon.protection',
    ];

    /**
     * The bots cost time on the server, so they do not play more often.
     */
    const MIN_BOT_INTERVAL = 300;

    /**
     * @return bool
     */
    public static function isSeason()
    {
        return config('universe.current') === static::SEASON;
    }

    /**
     * Get the season whose galaxy is used at the moment.
     *
     * @return Season|null
     */
    public static function season()
    {
        return config('universe.season');
    }

    /**
     * Is it the planet which decides the season?
     *
     * @return bool
     */
    public static function isArtifact(?Planet $planet)
    {
        return $planet && static::season()?->artifact_planet_id === (int) $planet->id;
    }

    /**
     * Use the tables and the rules of the season.
     */
    public static function enter(Season $season)
    {
        if (static::isSeason()) {
            throw new LogicException('The season is already used.');
        }

        $values = static::values($season);
        $base = [];

        foreach (array_keys($values) as $key) {
            $base[$key] = config($key);
        }

        config($values + [
            'universe.base' => $base,
            'universe.season' => $season,
            'universe.current' => static::SEASON,
        ]);

        static::reset(static::PREFIX);
    }

    /**
     * Go back to the main game.
     */
    public static function leave()
    {
        if (! static::isSeason()) {
            return;
        }

        config(config('universe.base') + [
            'universe.base' => null,
            'universe.season' => null,
            'universe.current' => static::MAIN,
        ]);

        static::reset('');
    }

    /**
     * Do something in the galaxy of the season. The models must not leave the
     * callback, because they would be saved in the other galaxy.
     *
     * @return mixed
     */
    public static function inSeason(Season $season, callable $callback)
    {
        if (static::isSeason()) {
            return $callback();
        }

        static::enter($season);

        try {
            return $callback();
        } finally {
            static::leave();
        }
    }

    /**
     * Do something in the main game.
     *
     * @return mixed
     */
    public static function inMain(callable $callback)
    {
        if (! static::isSeason()) {
            return $callback();
        }

        $season = static::season();

        static::leave();

        try {
            return $callback();
        } finally {
            static::enter($season);
        }
    }

    /**
     * Add the prefix to the tables of a raw expression, for example of
     * "units.supply * 2".
     *
     * @return string
     */
    public static function sql($expression)
    {
        return preg_replace('/\b([a-z_]+)\.(?=[a-z_])/', DB::getTablePrefix().'$1.', $expression);
    }

    /**
     * Get the changed configuration of the season.
     *
     * @return array
     */
    protected static function values(Season $season)
    {
        $speed = max(0.1, $season->speed);
        $store = config('cache.default');

        $values = [
            'app.speed' => config('app.speed') * $speed,
            'game.fairness.protection_days' => (int) ceil(config('game.fairness.protection_days') / $speed),
            'game.bot.interval' => (int) min(
                config('game.bot.interval'), max(static::MIN_BOT_INTERVAL, config('game.bot.interval') / $speed)
            ),
            // The channel belongs to the main game.
            'game.news.is_discord_enabled' => false,
            'starmap.density' => $season->size / 100,
            'starmap.scale' => sqrt($season->size / 100),
            'starmap.absolute_dir' => public_path('tile-season'),
            'starmap.version_file' => storage_path('app/starmap-version-season'),
            'cache.default' => 'season',
            'cache.stores.season' => array_merge(config("cache.stores.{$store}"), [
                'path' => storage_path('framework/cache/season'),
                'prefix' => config('cache.prefix').'_season',
            ]),
        ];

        foreach (static::TIMES as $key) {
            $values[$key] = max(1, (int) round(config($key) / $speed));
        }

        return $values;
    }

    /**
     * Forget everything that has been read from the other galaxy.
     */
    protected static function reset($prefix)
    {
        DB::connection()->setTablePrefix($prefix);

        $app = app();

        foreach (array_keys($app->getBindings()) as $abstract) {
            if (str_starts_with($abstract, 'App\\Game\\')) {
                $app->forgetInstance($abstract);
            }
        }

        foreach ([SettingManager::class, Generator::class, Renderer::class, 'cache.store'] as $abstract) {
            $app->forgetInstance($abstract);
        }
    }
}
