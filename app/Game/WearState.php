<?php

namespace App\Game;

use App\Models\Construction;
use App\Models\Expedition;
use App\Models\Grid;
use App\Models\Mission;
use App\Models\Planet;
use App\Models\Research;
use App\Models\Shield;
use App\Models\Stock;
use App\Models\Training;
use App\Models\User;
use App\Models\UserTechnology;
use App\Support\Appearance;
use App\Support\WebPush;
use App\Transformers\FleetRowTransformer;
use App\Transformers\UserTransformer;
use Illuminate\Support\Collection;

/**
 * Everything the watch shows, short and in one answer to save its battery.
 */
class WearState
{
    const LIST_LIMIT = 12;

    protected $images;

    public function __construct(
        protected EmpireManager $empireManager,
        protected FleetManager $fleetManager,
        protected ProgressManager $progressManager,
        protected StorageManager $storageManager,
        protected TaskManager $taskManager,
        protected OfficerManager $officerManager,
        protected AdviceManager $adviceManager
    ) {
    }

    /**
     * @return array
     */
    public function state(User $user)
    {
        $values = app(UserTransformer::class)->transform($user);
        $shields = $user->findNotExpiredShields()->mapWithKeys(fn (Shield $shield) => [$shield->planet_id => $shield->remaining]);

        return [
            'push_key' => config('game.push.is_enabled') ? app(WebPush::class)->publicKey() : null,
            'user' => [
                'username' => $values['username'],
                'level' => $values['level'],
                'energy' => $values['energy'],
                'production_rate' => $values['production_rate'],
                'solarion' => $values['solarion'],
                'experience' => $values['experience'],
                'level_experience' => $values['level_experience'],
                'next_level_experience' => $values['next_level_experience'],
                'unread' => $values['mailbox'][MailboxManager::PLAYERS],
                'battles' => $values['mailbox'][MailboxManager::BATTLES],
            ],
            'alliance' => app(WearCommand::class)->alliance($user),
            'planets' => array_map(fn ($planet) => [
                'image' => $this->image('resource', $planet['resource_id']),
                'shield' => $shields->get($planet['id'], 0),
            ] + $planet, $this->empireManager->state($user)),
            'fleets' => $this->fleets($user),
            'rescues' => app(WearDefense::class)->rescues($user),
            'progress' => $this->progress($user),
            'tasks' => $this->tasks($user),
            'missions' => $this->missions($user),
            'expeditions' => $this->expeditions($user),
            'officers' => $this->officers($user),
            'advices' => array_map(
                fn ($advice) => ['title' => $advice['title'], 'text' => $advice['text']], $this->adviceManager->state($user)
            ),
            'prices' => [
                'shield' => (int) config('game.shield.solarion_count'),
                'speedup' => config('game.speedup.is_enabled') ? (int) config('game.speedup.cost') : null,
                'speedup_seconds' => (int) config('game.speedup.seconds'),
            ],
        ];
    }

    /**
     * The storage and the buildings of one planet.
     *
     * @return array
     */
    public function planet(User $user, Planet $planet)
    {
        $planet->setRelation('user', $user);
        $grids = $planet->grids()->with('building', 'upgrade')->whereNotNull('building_id')->get();

        return [
            'id' => $planet->id,
            'resources' => $planet->stocks()->with('resource')->get()
                ->map(fn (Stock $stock) => [
                    'image' => $this->image('resource', $stock->resource_id),
                    'name' => $stock->resource->translation('name'),
                    'quantity' => (int) $stock->setRelation('planet', $planet)->quantity,
                ])
                ->where('quantity', '>', 0)->sortByDesc('quantity')->values(),
            'buildings' => $grids->map(function (Grid $grid) use ($planet) {
                $grid->setRelation('planet', $planet);
                $next = $grid->upgradeBuilding();

                return [
                    'id' => $grid->id,
                    'image' => $this->image('building', $grid->building_id),
                    'name' => $grid->building->translation('name'),
                    'level' => $grid->level,
                    'cost' => $next ? (int) $next->construction_cost : null,
                    'time' => $next ? (int) $next->construction_time : null,
                    'remaining' => $grid->upgrade?->remaining,
                ];
            })->sortBy([['name', 'asc'], ['level', 'desc']])->values(),
        ];
    }

    protected function fleets(User $user)
    {
        $transformer = app(FleetRowTransformer::class);
        $types = trans('messages.movement.types');

        return array_map(fn ($fleets) => $fleets->take(static::LIST_LIMIT)->map(function ($movement) use ($transformer, $types) {
            $row = $transformer->transform($movement);

            return [
                'id' => $row['id'],
                'title' => $types[$row['type']] ?? '',
                'username' => $row['username'],
                'image' => $row['unit_id'] ? $this->image('unit', $row['unit_id']) : null,
                'quantity' => $row['quantity'],
                'from' => $row['from'],
                'to' => (string) $row['to'],
                'planet_id' => $movement->end_id,
                'remaining' => $row['remaining'],
                'duration' => $row['duration'],
                'is_mine' => $row['is_mine'],
                'is_return' => $row['is_return'],
            ];
        })->values(), $this->fleetManager->overview($user));
    }

    /**
     * @return array
     */
    protected function progress(User $user)
    {
        $state = $this->progressManager->state($user);
        $constructions = Construction::whereIn('grid_id', array_column($state['builds'], 'id'))->pluck('grid_id')->flip();
        $technologies = UserTechnology::where('user_id', $user->id)->whereNotNull('ended_at')->pluck('type', 'id');
        $trainings = Training::whereHas('grid.planet', fn ($query) => $query->where('user_id', $user->id))
            ->with('grid.planet', 'unit')->orderBy('ended_at')->get();

        return collect($state['builds'])->map(fn ($build) => [
            'type' => $constructions->has($build['id']) ? 'construction' : 'upgrade',
            'id' => $build['id'],
            'picture' => 'building',
            'image' => $this->image('building', $build['building_id']),
            'name' => $build['name'],
            'text' => $build['planet'],
            'level' => $build['level'],
            'remaining' => $build['remaining'],
        ])->concat(collect($state['researches'])->map(fn ($research) => [
            'type' => $research['type'],
            'id' => $research['type'] === 'technology'
                ? $technologies->get((int) substr($research['id'], strlen('technology-')))
                : $research['item_id'],
            'picture' => $research['type'],
            'image' => $research['type'] === 'technology' ? null : $this->image($research['type'], $research['item_id']),
            'name' => $research['name'],
            'text' => trans('messages.wear.research'),
            'level' => $research['level'],
            'remaining' => $research['remaining'],
        ]))->concat($trainings->toBase()->map(fn (Training $training) => [
            'type' => 'training',
            'id' => $training->grid_id,
            'picture' => 'unit',
            'image' => $this->image('unit', $training->unit_id),
            'name' => "{$training->quantity} × {$training->unit->translation('name')}",
            'text' => $training->grid->planet->display_name,
            'level' => null,
            'remaining' => $training->remaining,
        ]))->sortBy(fn ($item) => $item['remaining'] ?? PHP_INT_MAX)->take(2 * static::LIST_LIMIT)->values();
    }

    protected function tasks(User $user)
    {
        $state = $this->taskManager->state($user);
        $login = $state['login'];

        return [
            'claimable' => ($login['is_claimable'] ?? false ? 1 : 0) + count(array_filter($state['daily'], fn ($task) => $task['is_claimable'])),
            'login' => $login ? ['is_claimable' => $login['is_claimable'], 'streak' => $login['streak'], 'shields' => $login['shields']] : null,
            'daily' => array_map(fn ($task) => [
                'id' => $task['id'], 'title' => $task['title'], 'count' => $task['count'], 'target' => $task['target'],
                'is_claimed' => $task['is_claimed'], 'is_claimable' => $task['is_claimable'],
            ], $state['daily']),
        ];
    }

    protected function missions(User $user)
    {
        $quantities = $this->storageManager->resourceQuantities($user);
        $factor = app(EventManager::class)->factor(EventManager::MISSION);

        return $this->orders($user->findNotExpiredMissions()->load('resources'), 'resource', fn (Mission $mission) => [
            'energy' => (int) round($mission->energy * $factor),
            'experience' => (int) round($mission->experience * $factor),
            'can_finish' => $this->storageManager->covers($quantities, $mission->resources),
            'items' => $mission->resources,
        ], $quantities);
    }

    protected function expeditions(User $user)
    {
        $quantities = $this->storageManager->unitQuantities($user);
        $factor = app(EventManager::class)->factor(EventManager::MISSION);

        return $this->orders($user->findNotExpiredExpeditions()->load('units'), 'unit', fn (Expedition $expedition) => [
            'solarion' => (int) $expedition->solarion,
            'experience' => (int) round($expedition->experience * $factor),
            'can_finish' => $this->storageManager->covers($quantities, $expedition->units),
            'items' => $expedition->units,
        ], $quantities);
    }

    protected function orders(Collection $orders, $type, callable $values, array $quantities)
    {
        return $orders->toBase()
            ->map(function ($order) use ($type, $values, $quantities) {
                $values = $values($order);

                $values['items'] = $values['items']->toBase()->map(fn ($item) => [
                    'image' => $this->image($type, $item->id),
                    'name' => $item->translation('name'),
                    'quantity' => (int) $item->pivot->quantity,
                    'available' => (int) ($quantities['storage']->get($item->id, 0) + $quantities['planet']->get($item->id, 0)),
                ])->values();

                return ['id' => $order->id, 'remaining' => $order->remaining] + $values;
            })
            ->sortBy([['can_finish', 'desc'], ['remaining', 'asc']])
            ->take(static::LIST_LIMIT)
            ->values();
    }

    protected function officers(User $user)
    {
        if (! OfficerManager::isEnabled()) {
            return null;
        }

        $state = $this->officerManager->state($user);

        return [
            'offers' => $state['offers'],
            'officers' => $state['officers']->map(fn ($officer) => [
                'type' => $officer['type'],
                'name' => trans("messages.officer.types.{$officer['type']}.name"),
                'text' => trans("messages.officer.types.{$officer['type']}.text"),
                'is_active' => $officer['is_active'],
                'can_try' => $officer['can_try'],
                'expires_at' => $officer['expires_at'],
            ]),
        ];
    }

    /**
     * New units and resources use the picture of an original one.
     */
    protected function image($type, $id)
    {
        $this->images ??= Appearance::map();

        return (int) ($this->images[$type]->{$id} ?? $id);
    }
}
