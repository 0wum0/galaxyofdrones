<?php

namespace App\Support;

use App\Models\Unit;

/**
 * The later drones. New games get them from the seeder and old games from the
 * migration, so both use this list.
 */
class Drones
{
    const FIELDS = [
        'speed', 'attack', 'defense', 'supply', 'train_cost', 'train_time', 'capacity', 'detection',
        'research_experience', 'research_cost', 'research_time',
    ];

    /**
     * The image, the type, the ability and the values of each drone.
     */
    const ALL = [
        'Vulcan' => [9, Unit::TYPE_MINER, Unit::ABILITY_MINING, [2, 1, 5, 10, 400, 1800, 200, null, null, null, null]],
        'Hermes' => [10, Unit::TYPE_TRANSPORTER, null, [5, 1, 1, 6, 420, 1500, 60, null, 7500, 15000, 30000]],
        'Atlas' => [11, Unit::TYPE_TRANSPORTER, null, [1, 1, 20, 40, 1900, 6000, 700, null, 30000, 60000, 120000]],
        'Argus' => [12, Unit::TYPE_SCOUT, null, [4, 1, 5, 20, 900, 4500, null, 150, 22500, 45000, 90000]],
        'Heimdall' => [13, Unit::TYPE_SENTRY, Unit::ABILITY_SENSOR, [2, 1, 10, 30, 2500, 7200, null, 120, 25000, 50000, 100000]],
        'Nyx' => [14, Unit::TYPE_FIGHTER, Unit::ABILITY_STEALTH, [5, 60, 20, 3, 420, 2100, 10, null, 35000, 70000, 140000]],
        'Valkyrie' => [15, Unit::TYPE_FIGHTER, null, [7, 40, 30, 2, 340, 1800, 5, null, 22500, 45000, 90000]],
        'Aegis' => [16, Unit::TYPE_FIGHTER, null, [2, 5, 320, 8, 780, 3600, null, null, 32500, 65000, 130000]],
        'Asklepios' => [17, Unit::TYPE_FIGHTER, Unit::ABILITY_REPAIR, [3, 5, 40, 6, 900, 3600, null, null, 45000, 90000, 180000]],
        'Minotaur' => [18, Unit::TYPE_FIGHTER, null, [3, 45, 40, 5, 520, 2400, 150, null, 27500, 55000, 110000]],
        'Thor' => [19, Unit::TYPE_HEAVY_FIGHTER, Unit::ABILITY_BREAKER, [1, 220, 60, 14, 6500, 6000, null, null, 75000, 150000, 300000]],
    ];

    /**
     * The descriptions, the translations are in the language files.
     */
    const TEXTS = [
        'Vulcan' => 'Mines rich asteroids and brings the ore home. It also salvages wrecks.',
        'Hermes' => 'Fast freighter for urgent cargo. Flies so quickly that pirates rarely catch it, but carries less.',
        'Atlas' => 'Giant freighter with a huge hold. Slow, so give it an escort.',
        'Argus' => 'Deep space scout with a hundred eyes. Sees even well guarded planets.',
        'Heimdall' => 'Watches from the orbit of your planet: the sensors of the planet reach further.',
        'Nyx' => 'Stealth fighter. A fleet of only Nyx is invisible on the starmap of strangers.',
        'Valkyrie' => 'Interceptor and the fastest drone of all. Catches fleets which nobody else can reach.',
        'Aegis' => 'Flying shield. Hardly dangerous, but the best defender of planets and convoys.',
        'Asklepios' => 'Repair drone. After a won battle it saves up to 30 % of the lost drones.',
        'Minotaur' => 'Raider with a big hold. Brings home much more loot than any other fighter.',
        'Thor' => 'Heavy bomber. Breaks the shields of the buildings and tears them down.',
    ];

    /**
     * Get the attributes of all drones.
     *
     * @return array
     */
    public static function rows()
    {
        return array_map(function ($name) {
            [$sprite, $type, $ability, $values] = static::ALL[$name];

            return [
                'name' => ['en' => $name],
                'description' => ['en' => static::TEXTS[$name]],
                'type' => $type,
                'ability' => $ability,
                'sprite_id' => $sprite,
                // Everyone needs the mining drone, because the asteroids are there from the start.
                'is_unlocked' => $name === 'Vulcan',
            ] + array_combine(static::FIELDS, $values);
        }, array_keys(static::ALL));
    }
}
