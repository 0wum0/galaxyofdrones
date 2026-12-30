<?php

namespace App\Game;

use App\Models\Building;
use App\Models\Enemy;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;

/**
 * Tells a player what is worth doing now. The most important advice comes first.
 */
class AdviceManager
{
    /**
     * Nobody needs more than a few advices at once.
     */
    const LIMIT = 6;

    /**
     * Only these planets are searched for buildings, the current one first.
     */
    const PLANET_LIMIT = 5;

    /**
     * From this share on the player should think about a bigger storage.
     */
    const STORAGE_SHARE = .7;

    /**
     * From this share on there is a lot of place for new drones.
     */
    const FREE_SUPPLY_SHARE = .3;

    const IMAGES = [
        'threat' => 'push-alert',
        'mission' => 'achievement-mission',
        'full' => 'technology-storage',
        'energy' => 'technology-energy',
        'build' => 'technology-construction',
        'storage' => 'technology-storage',
        'upgrade' => 'push-build',
        'path' => 'path-explorer',
        'research' => 'occupy-research',
        'training' => 'achievement-train',
        'pirate' => 'achievement-pirate',
        'alliance' => 'banner-alliance',
    ];

    /**
     * Constructor.
     */
    public function __construct(
        protected EmpireManager $empireManager,
        protected EnemyManager $enemyManager,
        protected TechnologyManager $technologyManager
    ) {
    }

    /**
     * Get the advices of the player.
     *
     * @return array
     */
    public function state(User $user)
    {
        if ($user->isOnVacation()) {
            return [];
        }

        $planets = collect($this->empireManager->state($user))->sortByDesc('is_current')->values();
        $advices = [];

        foreach ($this->all($user, $planets) as $advice) {
            $advices[] = $advice;

            if (count($advices) >= static::LIMIT) {
                break;
            }
        }

        return $advices;
    }

    /**
     * The later ones are only searched if they are needed.
     *
     * @return \Generator
     */
    protected function all(User $user, $planets)
    {
        foreach ($planets->where('threats', '>', 0)->take(1) as $planet) {
            yield $this->window('threat', 'fleets-click', $planet['id'], ['planet' => $planet['name']]);
        }

        if ($user->findNotExpiredMissions()->contains(fn ($mission) => $mission->isCompletable())) {
            yield $this->window('mission', 'mothership-click', 0, [], 'cargo');
        }

        $models = Planet::whereIn('id', $planets->take(static::PLANET_LIMIT)->pluck('id'))->get()->each->setRelation('user', $user)->keyBy('id');
        $grids = Grid::whereIn('planet_id', $models->keys())->with('building', 'construction', 'upgrade', 'training')->get()
            ->each(fn (Grid $grid) => $grid->setRelation('planet', $models[$grid->planet_id]))
            ->groupBy('planet_id');
        $planets = $planets->whereIn('id', $models->keys());

        foreach ($planets->where('is_full', true)->take(1) as $planet) {
            // To transmute is free and helps at once.
            $grid = $this->find($grids[$planet['id']], Building::TYPE_PRODUCER) ?? $this->find($grids[$planet['id']], Building::TYPE_CONTAINER);

            if ($grid) {
                yield $this->building('full', $grid, $planet);
            }
        }

        yield from $this->builds($user, $planets, $grids);
        yield from $this->researches($user);
        yield from $this->trainings($user, $planets, $grids);

        if ($this->enemyManager->findByUser($user)->contains(fn (Enemy $enemy) => $enemy->type === Enemy::TYPE_PIRATE)) {
            yield $this->window('pirate', 'enemy-click');
        }

        if (! $user->alliance_id) {
            yield $this->window('alliance', 'alliance-click');
        }
    }

    /**
     * The planets where nobody builds anything.
     */
    protected function builds(User $user, $planets, $grids)
    {
        $isPoor = false;
        $count = 0;

        foreach ($planets->where('builds', 0) as $planet) {
            $fields = $grids[$planet['id']];

            $free = $fields->filter(fn (Grid $grid) => ! $grid->building_id && ! $grid->construction)
                ->sortByDesc('type')->unique('type')
                ->first(fn (Grid $grid) => $grid->constructionBuildings()->contains(fn ($building) => $user->hasEnergy($building->construction_cost)));

            if ($free) {
                yield $this->advice('build', $planet['id'], ['planet' => $planet['name']], ['grid' => $free->id, 'planet_id' => $planet['id']]);

                ++$count;
            } else {
                $upgrades = $fields->filter(fn (Grid $grid) => $grid->building_id && ! $grid->upgrade)
                    ->map(fn (Grid $grid) => ['grid' => $grid, 'cost' => $grid->upgradeBuilding()?->construction_cost])
                    ->whereNotNull('cost')
                    ->sortBy('cost');

                $affordable = $upgrades->filter(fn ($upgrade) => $user->hasEnergy($upgrade['cost']));
                $isPoor = $isPoor || ($affordable->isEmpty() && $upgrades->isNotEmpty());

                $storage = $planet['used_capacity'] >= $planet['capacity'] * static::STORAGE_SHARE
                    ? $affordable->first(fn ($upgrade) => $upgrade['grid']->building->type == Building::TYPE_CONTAINER)
                    : null;

                if ($upgrade = $storage ?? $affordable->first()) {
                    yield $this->building($storage ? 'storage' : 'upgrade', $upgrade['grid'], $planet);

                    ++$count;
                }
            }

            if ($count >= 2) {
                return;
            }
        }

        if (! $isPoor || $count) {
            return;
        }

        foreach ($planets->where('used_capacity', '>', 0)->sortByDesc('used_capacity') as $planet) {
            if ($grid = $this->find($grids[$planet['id']], Building::TYPE_PRODUCER)) {
                yield $this->building('energy', $grid, $planet);

                return;
            }
        }
    }

    protected function researches(User $user)
    {
        $state = $this->technologyManager->state($user);

        if ($state['is_enabled'] && ! $state['path'] && $state['can_choose']) {
            yield $this->window('path', 'mothership-click', 'path', [], 'technology');
        } else {
            $item = collect($this->technologyManager->available($user))
                ->filter(fn ($item) => $user->hasEnergy($item['cost']))
                ->sortBy('cost')
                ->first();

            if ($item) {
                $name = trans("messages.technology.types.{$item['type']}.name");

                yield ['image' => NewsManager::image("technology-{$item['type']}")]
                    + $this->window('technology', 'mothership-click', $item['type'], ['name' => $name], 'technology');
            }
        }

        if ($user->researches()->exists()) {
            return;
        }

        $unit = $user->findAvailableUnits()->filter(fn (Unit $unit) => $user->hasEnergy($unit->research_cost))->sortBy('research_cost')->first();

        if ($unit) {
            yield $this->window('research', 'mothership-click', $unit->id, ['name' => $unit->translation('name')], 'laboratory');
        }
    }

    protected function trainings(User $user, $planets, $grids)
    {
        foreach ($planets->where('trainings', 0) as $planet) {
            if (! $planet['supply'] || $planet['supply'] - $planet['used_supply'] < $planet['supply'] * static::FREE_SUPPLY_SHARE) {
                continue;
            }

            $grid = $this->find($grids[$planet['id']], Building::TYPE_TRAINER);

            if ($grid && $grid->trainingUnits()->contains(fn (Unit $unit) => $unit->pivot->is_researched && $user->hasEnergy($unit->train_cost * 10))) {
                yield $this->building('training', $grid, $planet);

                return;
            }
        }
    }

    protected function find($grids, $type)
    {
        return $grids->first(fn (Grid $grid) => $grid->building && $grid->building->type == $type && ! $grid->upgrade);
    }

    protected function building($key, Grid $grid, array $planet)
    {
        return $this->advice($key, $grid->id, [
            'planet' => $planet['name'],
            'building' => $grid->building->translation('name'),
            'level' => $grid->level + 1,
        ], ['grid' => $grid->id, 'planet_id' => $planet['id']]);
    }

    protected function window($key, $event, $id = 0, array $replace = [], $value = null)
    {
        return $this->advice($key, $id, $replace, ['event' => $event, 'value' => $value]);
    }

    protected function advice($key, $id, array $replace, array $target)
    {
        return [
            'id' => "{$key}-{$id}",
            'title' => __("messages.advice.types.{$key}.title", $replace),
            'text' => __("messages.advice.types.{$key}.text", $replace),
            'image' => isset(static::IMAGES[$key]) ? NewsManager::image(static::IMAGES[$key]) : null,
            'target' => $target,
        ];
    }
}
