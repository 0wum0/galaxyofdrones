<?php

namespace App\Game;

use App\Contracts\Battle\Simulator as SimulatorContract;
use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Jobs\Move as MoveJob;
use App\Models\AllianceTransfer;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Population;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\UnderAttack;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Events\Dispatcher as Event;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

class MovementManager
{
    /**
     * The auth instance.
     *
     * @var Auth
     */
    protected $auth;

    /**
     * The bus instance.
     *
     * @var Bus
     */
    protected $bus;

    /**
     * The event instance.
     *
     * @var Event
     */
    protected $event;

    /**
     * The simulator instance.
     *
     * @var SimulatorContract
     */
    protected $simulator;

    /**
     * The storage manager instance.
     *
     * @var StorageManager
     */
    protected $storageManager;

    /**
     * The task manager instance.
     *
     * @var TaskManager
     */
    protected $taskManager;

    /**
     * The enemy manager instance.
     *
     * @var EnemyManager
     */
    protected $enemyManager;

    /**
     * Constructor.
     */
    public function __construct(Auth $auth, Bus $bus, Event $event, SimulatorContract $simulator, StorageManager $storageManager, TaskManager $taskManager, EnemyManager $enemyManager)
    {
        $this->auth = $auth;
        $this->bus = $bus;
        $this->event = $event;
        $this->simulator = $simulator;
        $this->storageManager = $storageManager;
        $this->taskManager = $taskManager;
        $this->enemyManager = $enemyManager;
    }

    /**
     * Create scout.
     *
     * @param int $quantity
     *
     * @return Movement
     */
    public function createScout(Planet $planet, Unit $unit, $quantity, $hasPost = false)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();
        app(TechnologyManager::class)->tune($user, $unit);

        if ($hasPost) {
            app(EspionageManager::class)->pay($user, $planet);
        }

        $travelTime = round(
            $planet->travelTimeTo($user->current) / $unit->speed
        );

        $travelTime = app(TaskManager::class)->guidedTime($user, $travelTime, TaskManager::SCOUT);

        $movement = Movement::create([
            'start_id' => $user->current->id,
            'end_id' => $planet->id,
            'user_id' => $user->id,
            'type' => Movement::TYPE_SCOUT,
            'has_post' => (bool) $hasPost,
            'ended_at' => Carbon::now()->addSeconds($travelTime),
        ]);

        $this->storageManager->decrementPopulation(
            $user->current, $unit, $quantity
        );

        $movement->units()->attach($unit->id, [
            'quantity' => $quantity,
        ]);

        $this->dispatchJobAndEvents($movement);

        return $movement;
    }

    /**
     * Create attack.
     *
     * @param Collection|Unit[] $units
     *
     * @return Movement
     */
    public function createAttack(Planet $planet, Collection $units, BaseCollection $quantities)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();
        app(TechnologyManager::class)->tune($user, $units);

        $travelTime = round(
            $planet->travelTimeTo($user->current) / $units->min('speed')
        );

        $movement = Movement::create([
            'start_id' => $user->current->id,
            'end_id' => $planet->id,
            'user_id' => $user->id,
            'type' => Movement::TYPE_ATTACK,
            'enemy_id' => $planet->user_id ? null : $planet->enemy?->id,
            'ended_at' => Carbon::now()->addSeconds($travelTime),
        ]);

        foreach ($units as $unit) {
            $this->storageManager->decrementPopulation(
                $user->current, $unit, $quantities->get($unit->id)
            );

            $movement->units()->attach($unit->id, [
                'quantity' => $quantities->get($unit->id),
            ]);
        }

        app(FairnessManager::class)->attack($user, $planet->user);

        $this->dispatchJobAndEvents($movement);

        if ($planet->user_id) {
            app(StationManager::class)->warn($planet);

            $planet->user->notify(
                new UnderAttack()
            );

            app(VoiceManager::class)->say($planet->user, VoiceManager::ATTACK, 'attack', ['planet' => $planet->display_name]);

            app(DiscordManager::class)->notify($planet->user, 'attack', trans('messages.discord.attack', [
                'planet' => $planet->display_name,
            ]), trans('messages.discord.attack_text', [
                'time' => $movement->ended_at->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
            ]));
        }

        return $movement;
    }

    /**
     * Create occupy.
     *
     * @return Movement
     */
    public function createOccupy(Planet $planet, Unit $unit)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();
        app(TechnologyManager::class)->tune($user, $unit);

        $travelTime = round(
            $planet->travelTimeTo($user->current) / $unit->speed
        );

        $movement = Movement::create([
            'start_id' => $user->current->id,
            'end_id' => $planet->id,
            'user_id' => $user->id,
            'type' => Movement::TYPE_OCCUPY,
            'ended_at' => Carbon::now()->addSeconds($travelTime),
        ]);

        $this->storageManager->decrementPopulation(
            $user->current, $unit, config('game.planet.settler_count')
        );

        $movement->units()->attach($unit->id, [
            'quantity' => config('game.planet.settler_count'),
        ]);

        app(FairnessManager::class)->attack($user, $planet->user);

        $this->dispatchJobAndEvents($movement);

        return $movement;
    }

    /**
     * Create support.
     *
     * @param Collection|Unit[] $units
     *
     * @return Movement
     */
    public function createSupport(Planet $planet, Collection $units, BaseCollection $quantities)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();
        app(TechnologyManager::class)->tune($user, $units);

        $travelTime = round(
            $planet->travelTimeTo($user->current) / $units->min('speed')
        );

        app(AidManager::class)->track($user, $planet->user, AllianceTransfer::UNITS, $units->sum(
            fn (Unit $unit) => app(MarketManager::class)->value($unit) * $quantities->get($unit->id)
        ));

        $movement = Movement::create([
            'start_id' => $user->current->id,
            'end_id' => $planet->id,
            'user_id' => $user->id,
            'type' => Movement::TYPE_SUPPORT,
            'ended_at' => Carbon::now()->addSeconds($travelTime),
        ]);

        return $this->createSupportOrPatrol(
            $movement, $units, $quantities
        );
    }

    /**
     * Create transport.
     *
     * @param Collection|\App\Models\Resource[] $resources
     * @param int                               $quantity
     *
     * @return Movement
     */
    public function createTransport(Planet $planet, Unit $unit, Collection $resources, $quantity, BaseCollection $quantities, ?BaseCollection $escort = null)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();
        app(TechnologyManager::class)->tune($user, $unit);

        $speed = $this->escortSpeed($user, $unit, $escort);

        $travelTime = round(
            $planet->travelTimeTo($user->current) / $speed
        );

        app(AidManager::class)->track($user, $planet->user, AllianceTransfer::RESOURCES, $resources->sum(
            fn (Resource $resource) => app(MarketManager::class)->value($resource) * $quantities->get($resource->id)
        ));

        $movement = Movement::create([
            'start_id' => $user->current->id,
            'end_id' => $planet->id,
            'user_id' => $user->id,
            'type' => Movement::TYPE_TRANSPORT,
            'ended_at' => Carbon::now()->addSeconds($travelTime),
        ]);

        return $this->createTransportOrTrade(
            $movement, $unit, $resources, $quantity, $quantities, $escort
        );
    }

    /**
     * Create trade.
     *
     * @param Collection|\App\Models\Resource[] $resources
     * @param int                               $quantity
     *
     * @return Movement
     */
    public function createTrade(Building $building, Unit $unit, Collection $resources, $quantity, BaseCollection $quantities, ?BaseCollection $escort = null)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();
        app(TechnologyManager::class)->tune($user, $unit);

        $speed = $this->escortSpeed($user, $unit, $escort);

        $travelTime = round(
            $user->capital->travelTimeTo($user->current) / $speed * (1 - $building->trade_time_bonus)
        );

        $movement = Movement::create([
            'start_id' => $user->current->id,
            'end_id' => $user->capital_id,
            'user_id' => $user->id,
            'type' => Movement::TYPE_TRADE,
            'ended_at' => Carbon::now()->addSeconds($travelTime),
        ]);

        return $this->createTransportOrTrade(
            $movement, $unit, $resources, $quantity, $quantities, $escort
        );
    }

    /**
     * Create capital trade.
     *
     * @param Collection|\App\Models\Resource[] $resources
     */
    public function createCapitalTrade(Collection $resources, BaseCollection $quantities)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();

        foreach ($resources as $resource) {
            $this->storageManager->decrementStock(
                $user->capital, $resource, $quantities->get($resource->id), true
            );

            $userResource = $user->resources->firstWhere('id', $resource->id);

            if (! $userResource) {
                $user->resources()->attach($resource->id, [
                    'is_researched' => false,
                    'quantity' => $quantities->get($resource->id),
                ]);
            } else {
                $userResource->pivot->update([
                    'quantity' => $userResource->pivot->quantity + $quantities->get($resource->id),
                ]);
            }
        }

        $this->taskManager->track($user, TaskManager::TRADE, $resources->sum(
            fn (Resource $resource) => $quantities->get($resource->id)
        ));

        $this->event->dispatch(
            new PlanetUpdated($user->capital_id)
        );
    }

    /**
     * Create patrol.
     *
     * @param Collection|Unit[] $units
     *
     * @return Movement
     */
    public function createPatrol(Building $building, Collection $units, BaseCollection $quantities)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();
        app(TechnologyManager::class)->tune($user, $units);

        $travelTime = round(
            $user->capital->travelTimeTo($user->current) / $units->min('speed') * (1 - $building->trade_time_bonus)
        );

        $movement = Movement::create([
            'start_id' => $user->current->id,
            'end_id' => $user->capital_id,
            'user_id' => $user->id,
            'type' => Movement::TYPE_PATROL,
            'ended_at' => Carbon::now()->addSeconds($travelTime),
        ]);

        return $this->createSupportOrPatrol(
            $movement, $units, $quantities
        );
    }

    /**
     * Create capital patrol.
     *
     * @param Collection|Unit[] $units
     */
    public function createCapitalPatrol(Collection $units, BaseCollection $quantities)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();

        foreach ($units as $unit) {
            $this->storageManager->decrementPopulation(
                $user->capital, $unit, $quantities->get($unit->id), true
            );

            $userUnit = $user->units->firstWhere('id', $unit->id);

            if (! $userUnit) {
                $user->units()->attach($unit->id, [
                    'is_researched' => false,
                    'quantity' => $quantities->get($unit->id),
                ]);
            } else {
                $userUnit->pivot->update([
                    'quantity' => $userUnit->pivot->quantity + $quantities->get($unit->id),
                ]);
            }
        }

        $this->event->dispatch(
            new PlanetUpdated($user->capital_id)
        );
    }

    /**
     * Finish.
     *
     * @throws \Exception|\Throwable
     */
    public function finish(Movement $movement)
    {
        switch ($movement->type) {
            case Movement::TYPE_SCOUT:
                $this->finishScout($movement);
                break;
            case Movement::TYPE_ATTACK:
                $this->finishAttack($movement);
                break;
            case Movement::TYPE_OCCUPY:
                $this->finishOccupy($movement);
                break;
            case Movement::TYPE_SUPPORT:
                $this->finishSupport($movement);
                break;
            case Movement::TYPE_TRANSPORT:
                $this->finishTransport($movement);
                break;
            case Movement::TYPE_TRADE:
                $this->finishTrade($movement);
                break;
            case Movement::TYPE_PATROL:
                $this->finishPatrol($movement);
                break;
            case Movement::TYPE_DELIVERY:
                $this->finishDelivery($movement);
                break;
            case Movement::TYPE_SALVAGE:
                app(DiscoveryManager::class)->salvage($movement);
                break;
            case Movement::TYPE_SIEGE:
            case Movement::TYPE_GUARD:
                if (! app(SiegeManager::class)->arrive($movement)) {
                    $this->dispatchEvents($movement);

                    return;
                }

                break;
            case Movement::TYPE_MOON:
                if (! app(MoonManager::class)->arrive($movement)) {
                    $this->dispatchEvents($movement);

                    return;
                }

                break;
            case Movement::TYPE_STATION:
                if (! app(StationManager::class)->arrive($movement)) {
                    $this->dispatchEvents($movement);

                    return;
                }

                break;
            case Movement::TYPE_JOIN:
                app(GroupManager::class)->arrive($movement);
                break;
            case Movement::TYPE_INTERCEPT:
            case Movement::TYPE_ESCORT:
                if (! app(FleetManager::class)->arrive($movement)) {
                    $this->dispatchEvents($movement);

                    return;
                }

                break;
        }

        app(FleetManager::class)->release($movement);
        $movement->delete();

        $this->dispatchEvents($movement);
    }

    /**
     * Finish the scout.
     */
    protected function finishScout(Movement $movement)
    {
        if ($movement->end->hasShield() || $this->isFriendly($movement) || $this->isProtected($movement)) {
            app(EspionageManager::class)->refund($movement);
            $this->returnMovement($movement);
        } else {
            /** @var BattleLog $battleLog */
            $battleLog = $this->simulator->scout($movement);
            app(EspionageManager::class)->plant($movement, $battleLog);
            app(ContractManager::class)->scouted($battleLog);

            $this->taskManager->track($movement->user, TaskManager::SCOUT);

            $this->returnMovement(
                $movement, $battleLog->attackerUnits
            );
        }
    }

    /**
     * Finish the attack.
     */
    protected function finishAttack(Movement $movement)
    {
        $groupManager = app(GroupManager::class);

        if ($movement->end->hasShield() || $this->isFriendly($movement) || $this->isProtected($movement)) {
            $groupManager->sendHome($groupManager->partners($movement));
            $this->returnMovement($movement);
        } else {
            /** @var BattleLog $battleLog */
            $enemy = $movement->end->user_id ? null : $this->enemyManager->find($movement->end);

            // The fleet does not attack others if its enemy is gone.
            if ($movement->enemy_id != $enemy?->id || ($enemy && ! $enemy->isAttackableBy($movement->user))) {
                $groupManager->sendHome($groupManager->partners($movement));
                $this->returnMovement($movement);

                return;
            }

            $partners = $groupManager->fighters($movement);

            $battleLog = $enemy
                ? $this->enemyManager->attack($movement, $enemy, $partners)
                : $this->simulator->attack($movement, $partners);

            foreach (collect([$movement])->concat($partners)->unique('user_id') as $fleet) {
                $this->taskManager->track($fleet->user, TaskManager::ATTACK);
            }

            // Empty planets are no victory.
            if (! $enemy && $battleLog->winner == BattleLog::WINNER_ATTACKER
                && $battleLog->defenderUnits()->get()->sum('pivot.losses') > 0) {
                foreach ($groupManager->winners($movement, $partners) as $user) {
                    app(TournamentManager::class)->score($user, TournamentManager::BATTLE);
                }
            }

            app(NewsManager::class)->battle($battleLog);
            app(WarManager::class)->score($battleLog);
            app(FairnessManager::class)->claim($battleLog);
            app(DiscoveryManager::class)->battle($battleLog, $movement->end->x, $movement->end->y);

            // The report shows the ships of all, but everybody only gets the own ones back.
            $resources = $groupManager->divide($movement, $partners, $battleLog);

            $this->returnMovement($movement, $partners->isEmpty() ? $battleLog->attackerUnits : $movement->units, $resources);
        }
    }

    /**
     * Finish the occupy.
     */
    protected function finishOccupy(Movement $movement)
    {
        if ($movement->end->hasShield() || $this->isFriendly($movement) || $this->isProtected($movement) || $movement->end->enemy) {
            $this->returnMovement($movement);
        } else {
            /** @var BattleLog $battleLog */
            $battleLog = $this->simulator->occupy($movement);

            if ($battleLog->winner == BattleLog::WINNER_ATTACKER) {
                if (! $battleLog->attacker->occupy($battleLog->end)) {
                    $this->returnMovement(
                        $movement, $battleLog->attackerUnits
                    );
                } else {
                    $isOccupied = true;
                }
            }

            app(NewsManager::class)->battle($battleLog, $isOccupied ?? false);
            app(WarManager::class)->score($battleLog, $isOccupied ?? false);
            app(DiscoveryManager::class)->battle($battleLog, $movement->end->x, $movement->end->y);
            app(FairnessManager::class)->claim($battleLog);
        }
    }

    /**
     * Finish the support.
     */
    protected function finishSupport(Movement $movement)
    {
        if ($movement->end->isCapital()) {
            $this->transferPatrolUnits($movement);
            $this->transferTradeResources($movement);
        } else {
            $this->transferUnits($movement);
            $this->transferResources($movement);
        }
    }

    /**
     * Finish the transport movement.
     */
    protected function finishTransport(Movement $movement)
    {
        $this->transferResources($movement);
        $this->returnMovement($movement);
    }

    /**
     * Finish the trade movement.
     */
    protected function finishTrade(Movement $movement)
    {
        $this->transferTradeResources($movement);
        $this->taskManager->track($movement->user, TaskManager::TRADE, $movement->resources->sum('pivot.quantity'));
        $this->returnMovement($movement);

        $this->event->dispatch(
            new UserUpdated($movement->user_id)
        );
    }

    /**
     * Finish the patrol movement.
     */
    protected function finishPatrol(Movement $movement)
    {
        $this->transferPatrolUnits($movement);

        $this->event->dispatch(
            new UserUpdated($movement->user_id)
        );
    }

    /**
     * Create support or patrol.
     *
     * @param Collection|Unit[] $units
     *
     * @return Movement
     */
    protected function createSupportOrPatrol(Movement $movement, Collection $units, BaseCollection $quantities)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();

        foreach ($units as $unit) {
            $this->storageManager->decrementPopulation(
                $user->current, $unit, $quantities->get($unit->id)
            );

            $movement->units()->attach($unit->id, [
                'quantity' => $quantities->get($unit->id),
            ]);
        }

        $this->dispatchJobAndEvents($movement);

        return $movement;
    }

    /**
     * Create transport or trade.
     *
     * @param Collection|\App\Models\Resource[] $resources
     * @param int                               $quantity
     *
     * @return Movement
     */
    protected function createTransportOrTrade(Movement $movement, Unit $unit, Collection $resources, $quantity, BaseCollection $quantities, ?BaseCollection $escort = null)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();

        $this->storageManager->decrementPopulation(
            $user->current, $unit, $quantity
        );

        $movement->units()->attach($unit->id, [
            'quantity' => $quantity,
        ]);

        foreach ($escort ? Unit::findAllByIds($escort->keys()) : [] as $ship) {
            $this->storageManager->decrementPopulation(
                $user->current, $ship, $escort->get($ship->id)
            );

            $movement->units()->attach($ship->id, [
                'quantity' => $escort->get($ship->id),
            ]);
        }

        foreach ($resources as $resource) {
            $this->storageManager->decrementStock(
                $user->current, $resource, $quantities->get($resource->id)
            );

            $movement->resources()->attach($resource->id, [
                'quantity' => $quantities->get($resource->id),
            ]);
        }

        $this->dispatchJobAndEvents($movement);

        return $movement;
    }

    /**
     * Transfer the units.
     */
    protected function transferUnits(Movement $movement)
    {
        foreach ($movement->units as $unit) {
            /** @var Population $population */
            $population = $movement->end->populations()->firstOrNew([
                'unit_id' => $unit->id,
            ]);

            $population->setRelation('planet', $movement->end)
                ->setRelation('unit', $unit)
                ->incrementQuantity($unit->pivot->quantity);
        }
    }

    /**
     * Transfer the patrol units.
     */
    protected function transferPatrolUnits(Movement $movement)
    {
        // The planet can belong to another member of the alliance.
        $user = $movement->end->user ?: $movement->user;

        foreach ($movement->units as $unit) {
            $userUnit = $user->units->firstWhere('id', $unit->id);

            if (! $userUnit) {
                $user->units()->attach($unit->id, [
                    'is_researched' => false,
                    'quantity' => $unit->pivot->quantity,
                ]);
            } else {
                $userUnit->pivot->update([
                    'quantity' => $userUnit->pivot->quantity + $unit->pivot->quantity,
                ]);
            }
        }
    }

    /**
     * Transfer the resources.
     */
    protected function transferResources(Movement $movement)
    {
        foreach ($movement->resources as $resource) {
            /** @var \App\Models\Stock $stock */
            $stock = $movement->end->stocks()->firstOrNew([
                'resource_id' => $resource->id,
            ]);

            $stock->setRelation('planet', $movement->end)
                ->incrementQuantity($resource->pivot->quantity);
        }
    }

    /**
     * Transfer the trade resources.
     */
    protected function transferTradeResources(Movement $movement)
    {
        $user = $movement->end->user ?: $movement->user;

        foreach ($movement->resources as $resource) {
            $userResource = $user->resources->firstWhere('id', $resource->id);

            if (! $userResource) {
                $user->resources()->attach($resource->id, [
                    'is_researched' => false,
                    'quantity' => $resource->pivot->quantity,
                ]);
            } else {
                $userResource->pivot->update([
                    'quantity' => $userResource->pivot->quantity + $resource->pivot->quantity,
                ]);
            }
        }
    }

    /**
     * Start a return movement.
     *
     * @param Collection|\App\Models\Unit[]     $units
     * @param Collection|\App\Models\Resource[] $resources
     */
    protected function returnMovement(Movement $movement, ?Collection $units = null, ?Collection $resources = null)
    {
        $units = $units ?: $movement->units;

        if ($units->sum('pivot.quantity') > $units->sum('pivot.losses')) {
            $travelTime = max(1, (int) $movement->ended_at->diffInSeconds($movement->created_at, true) - $movement->waited);

            [$viaX, $viaY, $outX, $outY] = $movement->passage() ?: [null, null, null, null];

            // Who came through a wormhole finds the way back.
            $returnMovement = Movement::create([
                'via_x' => $outX,
                'via_y' => $outY,
                'out_x' => $viaX,
                'out_y' => $viaY,
                'start_id' => $movement->end_id,
                'end_id' => $movement->start_id,
                'user_id' => $movement->user_id,
                'type' => Movement::TYPE_SUPPORT,
                'ended_at' => Carbon::now()->addSeconds($travelTime),
            ]);

            foreach ($units as $unit) {
                $quantity = $unit->pivot->quantity - $unit->pivot->losses;

                if ($quantity) {
                    $returnMovement->units()->attach($unit->id, [
                        'quantity' => $quantity,
                    ]);
                }
            }

            if ($resources) {
                foreach ($resources as $resource) {
                    $quantity = $resource->pivot->losses;

                    if ($quantity) {
                        $returnMovement->resources()->attach($resource->id, [
                            'quantity' => $quantity,
                        ]);
                    }
                }
            }

            app(CommanderManager::class)->follow($movement, $returnMovement);
            $this->dispatchJob($returnMovement);
        }
    }

    /**
     * Send the goods to the mothership of the buyer. Resources need freighters, ships fly on their own.
     *
     * @param \App\Models\Resource|Unit $item
     *
     * @return Movement|null null if the goods are already there
     */
    public function deliver(User $seller, User $buyer, $item, int $quantity)
    {
        $freighter = $item instanceof Unit ? $item : Unit::findByType(Unit::TYPE_TRANSPORTER);

        if (! config('game.market.has_delivery') || ! $seller->capital || ! $buyer->capital
            || $seller->capital_id == $buyer->capital_id || ! $freighter?->speed || ($item instanceof Resource && ! $freighter->capacity)) {
            $this->storageManager->give($buyer, $item, $quantity);

            return null;
        }

        $seconds = min(config('game.market.max_delivery_time'), $seller->capital->travelTimeTo($buyer->capital) / $freighter->speed);

        $movement = Movement::create([
            'start_id' => $seller->capital_id,
            'end_id' => $buyer->capital_id,
            'user_id' => $buyer->id,
            'type' => Movement::TYPE_DELIVERY,
            'ended_at' => Carbon::now()->addSeconds(max(1, (int) $seconds)),
        ]);

        $movement->units()->attach($freighter->id, [
            'quantity' => $item instanceof Unit ? $quantity : (int) ceil($quantity / $freighter->capacity),
        ]);

        if ($item instanceof Resource) {
            $movement->resources()->attach($item->id, ['quantity' => $quantity]);
        }

        $this->dispatchJobAndEvents($movement);

        return $movement;
    }

    /**
     * The goods of the market have arrived. The freighters belong to the trade guild.
     */
    protected function finishDelivery(Movement $movement)
    {
        $items = $movement->resources->isNotEmpty() ? $movement->resources : $movement->units;

        foreach ($items as $item) {
            $this->storageManager->give($movement->user, $item, $item->pivot->quantity);
        }
    }

    /**
     * Start the fleet.
     */
    public function launch(Movement $movement)
    {
        $this->dispatchJobAndEvents($movement);
    }

    /**
     * Dispatch the job and events.
     */
    protected function dispatchJobAndEvents(Movement $movement)
    {
        app(CommanderManager::class)->board($movement);
        $this->dispatchJob($movement);
        $this->dispatchEvents($movement);
    }

    /**
     * Dispatch the job.
     */
    protected function dispatchJob(Movement $movement)
    {
        $this->bus->dispatch(
            (new MoveJob($movement->id))->delay($movement->remaining)
        );
    }

    /**
     * Dispatch the events.
     */
    protected function dispatchEvents(Movement $movement)
    {
        $this->event->dispatch(
            new PlanetUpdated($movement->start_id)
        );

        $this->event->dispatch(
            new PlanetUpdated($movement->end_id)
        );

        // The fleets of the player are shown on every planet.
        foreach (array_unique(array_filter([$movement->end->user_id, $movement->user_id])) as $userId) {
            $this->event->dispatch(
                new UserUpdated($userId)
            );
        }
    }

    /**
     * Is the target the own planet or the planet of an ally?
     *
     * @return bool
     */
    protected function isFriendly(Movement $movement)
    {
        return $movement->user_id == $movement->end->user_id
            || $movement->user->isCompanionOf($movement->end->user);
    }

    /**
     * The planet could have got a new owner since the start of the fleet.
     *
     * @return bool
     */
    protected function isProtected(Movement $movement)
    {
        return $movement->end->user && ! Universe::isArtifact($movement->end)
            && ($movement->end->user->isOnVacation()
                || app(FairnessManager::class)->isNewcomer($movement->end->user)
                || app(CouncilManager::class)->isTruce($movement->end->x, $movement->end->y));
    }

    /**
     * The convoy is as fast as its slowest ship.
     */
    protected function escortSpeed($user, Unit $unit, ?BaseCollection $escort)
    {
        if (! $escort || $escort->isEmpty()) {
            return $unit->speed;
        }

        return min($unit->speed, app(TechnologyManager::class)->tune($user, Unit::findAllByIds($escort->keys()))->min('speed'));
    }
}
