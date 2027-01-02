<?php

namespace App\Game;

use App\Models\Building;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Explains the drones, buildings and resources in simple words. Everything
 * comes from the database, so changes in the admin panel are always right.
 */
class LexiconManager
{
    const COMBAT_TYPES = [Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER];

    /**
     * The values of the buildings.
     */
    const BUILDING_VALUES = ['defense', 'detection', 'capacity', 'supply', 'mining_rate', 'production_rate'];

    /**
     * The values of the buildings in percent.
     */
    const BUILDING_BONUSES = ['defense_bonus', 'construction_time_bonus', 'trade_time_bonus', 'train_time_bonus', 'mining_bonus', 'repair_bonus', 'research_time_bonus'];

    /**
     * Get the whole lexicon.
     *
     * @return array
     */
    public function state(User $user)
    {
        return [
            'units' => $this->units($user),
            'buildings' => $this->buildings(),
            'resources' => $this->resources($user),
        ];
    }

    /**
     * Get the drones without the technologies of the player.
     *
     * @return Collection
     */
    protected function units(User $user)
    {
        $units = Unit::orderBy('sort_order')->get();
        $researched = $user->units()->wherePivot('is_researched', true)->pluck('units.id');
        $fighters = $units->whereIn('type', static::COMBAT_TYPES);

        return $units->map(fn (Unit $unit) => [
            'id' => $unit->id,
            'name' => $unit->translation('name'),
            'description' => $unit->translation('description'),
            'role' => trans("messages.lexicon.unit_types.{$unit->type}"),
            'ability' => $unit->ability ? trans("messages.abilities.{$unit->ability}") : null,
            'is_fighter' => $fighters->contains($unit),
            'is_known' => $unit->is_unlocked || $researched->contains($unit->id),
            'research_cost' => (int) $unit->research_cost,
            'values' => $this->values($unit, ['attack', 'defense', 'speed', 'capacity', 'detection', 'supply']),
            'cost' => (int) $unit->train_cost,
            'time' => (int) $unit->train_time,
        ] + ($fighters->contains($unit) ? $this->opponents($unit, $fighters) : []));
    }

    /**
     * Compare fleets which cost the same energy. In a battle only the attack of
     * the one side and the defense of the other side count.
     *
     * @return array
     */
    protected function opponents(Unit $unit, Collection $fighters)
    {
        $value = fn (Unit $unit, $attribute) => $unit->{$attribute} / max(1, $unit->train_cost);
        $names = fn (Collection $units) => $units->map(fn (Unit $unit) => [
            'id' => $unit->id,
            'name' => $unit->translation('name'),
        ])->values();

        return [
            'beats' => $names($fighters
                ->filter(fn (Unit $other) => $other->isNot($unit) && $value($unit, 'attack') > $value($other, 'defense'))
                ->sortBy(fn (Unit $other) => $value($other, 'defense'))),
            'loses' => $names($fighters
                ->filter(fn (Unit $other) => $other->isNot($unit) && $value($other, 'attack') > $value($unit, 'defense'))
                ->sortByDesc(fn (Unit $other) => $value($other, 'attack'))),
        ];
    }

    /**
     * Get the buildings at the first and at the last level.
     *
     * @return Collection
     */
    protected function buildings()
    {
        $buildings = Building::defaultOrder()->get()->keyBy('id');

        return $buildings->map(function (Building $building) use ($buildings) {
            $first = (clone $building)->applyModifiers(['level' => 1]);

            return [
                'id' => $building->id,
                'name' => $building->translation('name'),
                'description' => $building->translation('description'),
                'role' => trans("messages.lexicon.building_types.{$building->type}"),
                'end_level' => $building->end_level,
                'limit' => $building->limit,
                'parent' => $buildings->get($building->parent_id)?->translation('name'),
                'cost' => (int) $first->construction_cost,
                'time' => (int) $first->construction_time,
                'values' => $this->values($first, static::BUILDING_VALUES, $building),
                'bonuses' => $this->values($first, static::BUILDING_BONUSES, $building),
            ];
        })->values();
    }

    /**
     * Get the resources.
     *
     * @return Collection
     */
    protected function resources(User $user)
    {
        $researched = $user->resources()->wherePivot('is_researched', true)->pluck('resources.id');

        return Resource::orderBy('sort_order')->get()->map(fn (Resource $resource) => [
            'id' => $resource->id,
            'name' => $resource->translation('name'),
            'description' => $resource->translation('description'),
            'role' => trans('messages.lexicon.rarities.'.$this->rarity($resource->frequency)),
            'is_known' => $resource->is_unlocked || $researched->contains($resource->id),
            'research_cost' => (int) $resource->research_cost,
            'frequency' => (float) $resource->frequency,
            'efficiency' => (float) $resource->efficiency,
        ]);
    }

    protected function rarity($frequency)
    {
        return $frequency >= 0.8 ? 'common' : ($frequency >= 0.4 ? 'uncommon' : ($frequency >= 0.1 ? 'rare' : 'epic'));
    }

    /**
     * Get the values which are not empty.
     *
     * @return array
     */
    protected function values($item, array $names, $last = null)
    {
        return collect($names)->filter(fn ($name) => $item->{$name} !== null)->map(fn ($name) => [
            'name' => trans("validation.attributes.{$name}"),
            'value' => (float) $item->{$name},
        ] + ($last ? ['end_value' => (float) $last->{$name}] : []))->values();
    }
}
