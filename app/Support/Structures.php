<?php

namespace App\Support;

use App\Models\Building;

/**
 * The later buildings. New games get them from the seeder and old games from
 * the migration, so both use this list.
 */
class Structures
{
    /**
     * The image, the type, the needed building, the limit, the experience, the
     * cost, the time and the values of the highest level.
     */
    const ALL = [
        'Fusion Reactor' => [11, Building::TYPE_PRODUCER, 'Power Plant', 1, 3800, 22000, 380000, ['production_rate' => 600]],
        'Laser Tower' => [12, Building::TYPE_DEFENSIVE, 'Missile Turret', 3, 2600, 15000, 260000, ['defense' => 450]],
        'Deep Storage' => [13, Building::TYPE_CONTAINER, 'Warehouse', 1, 3000, 17500, 300000, ['capacity' => 60000]],
        'Orbital Hangar' => [14, Building::TYPE_CONTAINER, 'Drone Bay', 1, 3000, 17500, 300000, ['supply' => 60000]],
        'Nano Workshop' => [15, Building::TYPE_SUPPORT, 'Trade Office', 1, 4000, 24000, 400000, ['construction_time_bonus' => 0.15]],
        'Crystal Refinery' => [16, Building::TYPE_SUPPORT, 'Mine', 1, 3800, 22000, 380000, ['mining_bonus' => 0.2]],
        'Repair Dock' => [17, Building::TYPE_SUPPORT, 'Drone Factory', 1, 3600, 20500, 360000, ['repair_bonus' => 0.2]],
        'Research Academy' => [18, Building::TYPE_SUPPORT, 'Sensor Tower', 1, 4200, 25000, 420000, ['research_time_bonus' => 0.05]],
    ];

    /**
     * The descriptions, the translations are in the language files.
     */
    const TEXTS = [
        'Fusion Reactor' => 'Melts atoms like a small sun and brings much more energy than the power plant.',
        'Laser Tower' => 'Its beams burn through every armor. Much stronger than a missile turret.',
        'Deep Storage' => 'A huge vault deep under the ground for a lot of minerals.',
        'Orbital Hangar' => 'Offers space for whole fleets of drones.',
        'Nano Workshop' => 'Tiny robots help to build, so everything on this planet is finished sooner.',
        'Crystal Refinery' => 'Gets more minerals out of every mine of this planet.',
        'Repair Dock' => 'Saves a part of your lost drones after you have repelled an attack on this planet.',
        'Research Academy' => 'Makes your research faster. The academies of several planets work together.',
    ];

    /**
     * Create the buildings which are still missing.
     */
    public static function create()
    {
        $buildings = Building::all()->keyBy(fn (Building $building) => $building->name['en'] ?? $building->id);

        foreach (static::ALL as $name => [$sprite, $type, $parent, $limit, $experience, $cost, $time, $values]) {
            if ($buildings->has($name)) {
                continue;
            }

            // The admin can have renamed or deleted the needed building.
            $parentId = ($buildings->get($parent) ?? Building::where('type', Building::TYPE_CENTRAL)->first())?->id;

            $building = Building::create([
                'parent_id' => $parentId,
                'name' => ['en' => $name],
                'description' => ['en' => static::TEXTS[$name]],
                'type' => $type,
                'end_level' => 10,
                'limit' => $limit,
                'construction_experience' => $experience,
                'construction_cost' => $cost,
                'construction_time' => $time,
            ] + $values);

            $building->forceFill(['sprite_id' => $sprite])->save();
        }
    }
}
