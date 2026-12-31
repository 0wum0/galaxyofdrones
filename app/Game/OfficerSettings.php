<?php

namespace App\Game;

use App\Models\Building;
use App\Models\Grid;
use App\Models\Officer;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What the player can tell the officers. Whatever comes from the browser is
 * cleaned here, and what the player never touched has a sensible default.
 */
class OfficerSettings
{
    const MAX_RULES = 6;

    const MAX_SHIELDS = 10;

    const MAX_QUANTITY = 1000000000;

    const MAX_ENERGY = 1000000000000000;

    public function __construct(
        protected MarketManager $marketManager,
        protected OfficerJobs $jobs,
        protected TechnologyManager $technologyManager
    ) {
    }

    /**
     * Get complete and valid settings.
     *
     * @return array
     */
    public function clean($type, ?array $settings)
    {
        $settings = $settings ?: [];
        $number = fn ($key, $max, $default = 0) => is_numeric($settings[$key] ?? null)
            ? (int) max(0, min($max, $settings[$key]))
            : $default;
        $keep = ['keep' => $number('keep', static::MAX_ENERGY)];

        switch ($type) {
            case OfficerManager::BUILD:
            case OfficerManager::RESEARCH:
                return $this->lists($settings) + $keep;
            case OfficerManager::YARD:
                return ['targets' => $this->targets($settings['targets'] ?? null)] + $keep;
            case OfficerManager::GUARD:
                return [
                    'rescue' => (bool) ($settings['rescue'] ?? true),
                    // It costs Solarion, so the player has to want it.
                    'shield' => (bool) ($settings['shield'] ?? false),
                    'shields' => max(1, $number('shields', static::MAX_SHIELDS, 2)),
                ];
            case OfficerManager::MISSION:
                return [
                    'missions' => (bool) ($settings['missions'] ?? true),
                    'expeditions' => (bool) ($settings['expeditions'] ?? true),
                ];
            case OfficerManager::MARKET:
                return ['rules' => $this->rules($settings['rules'] ?? null)] + $keep;
            case OfficerManager::SUPPLY:
                return [
                    'missions' => (bool) ($settings['missions'] ?? true),
                    'relief' => (bool) ($settings['relief'] ?? true),
                ];
        }

        return [];
    }

    /**
     * Get what the player can choose from.
     *
     * @return array
     */
    public function options(User $user, Officer $officer)
    {
        switch ($officer->type) {
            case OfficerManager::BUILD:
                return $this->sort($this->buildings($user), $officer->settings);
            case OfficerManager::RESEARCH:
                return $this->sort($this->researches($user), $officer->settings);
            case OfficerManager::YARD:
                return $user->units()->wherePivot('is_researched', true)->orderBy('sort_order')->get()
                    ->toBase()->map(fn (Unit $unit) => [
                        'key' => (string) $unit->id,
                        'name' => $unit->translation('name'),
                        'count' => $this->jobs->owned($user, $unit),
                    ])->values()->all();
            case OfficerManager::MARKET:
                return $this->marketManager->items($user)->filter(fn ($item) => $item['value'] > 0)->values()->all();
        }

        return [];
    }

    /**
     * Get all keys in the order of the player without the unwanted ones.
     *
     * @return Collection
     */
    public function wanted(array $keys, array $settings)
    {
        return collect($this->sort(array_map(fn ($key) => ['key' => $key], $keys), $settings))->where('is_on', true)->pluck('key');
    }

    /**
     * Every kind of building the player owns.
     */
    protected function buildings(User $user)
    {
        return Building::whereIn('id', Grid::whereIn('planet_id', $user->planets()->select('id'))->whereNotNull('building_id')->select('building_id'))
            ->orderBy('id')->get()
            ->toBase()->map(fn (Building $building) => ['key' => (string) $building->id, 'name' => $building->translation('name')])->all();
    }

    /**
     * Everything the player has not researched yet.
     */
    protected function researches(User $user)
    {
        $list = collect();

        if ($resource = $user->findAvailableResource()) {
            $list->push(['key' => OfficerJobs::RESOURCE, 'name' => $resource->translation('name')]);
        }

        foreach ($user->findAvailableUnits() as $unit) {
            $list->push(['key' => "unit-{$unit->id}", 'name' => $unit->translation('name')]);
        }

        $state = $this->technologyManager->state($user);

        if ($state['is_enabled']) {
            $paths = collect($state['paths'])->where('key', $state['path'])->pluck('branches')->all();

            foreach (collect([$state['basics'], ...$paths])->flatten(2) as $item) {
                if ($item['level'] < $item['max_level']) {
                    $list->push(['key' => "tech-{$item['type']}", 'name' => $item['name'], 'level' => $item['level']]);
                }
            }
        }

        return $list->all();
    }

    /**
     * New things are at the end and wanted.
     */
    protected function sort(array $items, array $settings)
    {
        $order = array_flip($settings['order']);

        return collect($items)
            ->map(fn ($item) => $item + ['is_on' => ! in_array($item['key'], $settings['off'], true)])
            ->sortBy(fn ($item, $i) => $order[$item['key']] ?? count($order) + $i)
            ->values()
            ->all();
    }

    protected function lists(array $settings)
    {
        return collect(['order', 'off'])->mapWithKeys(fn ($name) => [
            $name => collect(is_array($settings[$name] ?? null) ? $settings[$name] : [])
                ->filter(fn ($key) => is_scalar($key) && preg_match('/^[a-z0-9_-]{1,40}$/', (string) $key))
                ->map(fn ($key) => (string) $key)
                ->unique()
                ->take(150)
                ->values()
                ->all(),
        ])->all();
    }

    protected function targets($targets)
    {
        return collect(is_array($targets) ? $targets : [])
            ->filter(fn ($quantity, $id) => ctype_digit((string) $id) && is_numeric($quantity) && $quantity >= 1)
            ->take(100)
            ->map(fn ($quantity) => (int) min(static::MAX_QUANTITY, $quantity))
            ->all();
    }

    protected function rules($rules)
    {
        $min = (int) ceil(config('game.market.min_factor') * 100);
        $max = (int) floor(config('game.market.max_factor') * 100);

        return collect(is_array($rules) ? $rules : [])
            ->filter(fn ($rule) => is_array($rule)
                && in_array($rule['side'] ?? null, ['buy', 'sell'], true)
                && is_string($rule['item'] ?? null)
                && preg_match('/^(resource|unit)-\d{1,9}$/', $rule['item']))
            // Whoever buys and sells the same thing only pays the fee.
            ->unique('item')
            ->take(static::MAX_RULES)
            ->map(fn ($rule) => [
                'side' => $rule['side'],
                'item' => $rule['item'],
                'percent' => (int) max($min, min($max, is_numeric($rule['percent'] ?? null) ? $rule['percent'] : 100)),
                'quantity' => (int) max(0, min(static::MAX_QUANTITY, is_numeric($rule['quantity'] ?? null) ? $rule['quantity'] : 0)),
            ])
            ->values()
            ->all();
    }
}
