<?php

namespace App\Game;

use App\Models\AllianceRequest;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\Enemy;
use App\Models\Grid;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Bounds;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * One turn of a bot. The managers check nothing, so everything what the
 * controllers check for a player is checked here.
 */
class BotTurn
{
    /**
     * The path of the technology tree by behavior.
     */
    const PATHS = [1 => 'trader', 2 => 'explorer', 3 => 'warrior'];

    /**
     * The limits by the skill.
     *
     * @var array
     */
    const PLANETS_PER_TURN = [1 => 2, 2 => 4, 3 => 8];
    const CONSTRUCTIONS_PER_TURN = [1 => 1, 2 => 3, 3 => 6];
    const MAX_PLANETS = [1 => 3, 2 => 6, 3 => 12];

    /**
     * The limits by the behavior.
     *
     * @var array
     */
    const TRAINING_SHARE = [1 => 0.15, 2 => 0.3, 3 => 0.5];
    const ATTACK_CHANCE = [1 => 0, 2 => 25, 3 => 60];

    const TRANSPORTER_COUNT = 5;
    const SEARCH_RADIUS = 8192;

    /**
     * The bot.
     *
     * @var User
     */
    protected $bot;

    /**
     * Constructor.
     */
    public function __construct(
        protected BotManager $botManager,
        protected ConstructionManager $constructionManager,
        protected ExpeditionManager $expeditionManager,
        protected MissionManager $missionManager,
        protected MovementManager $movementManager,
        protected ResearchManager $researchManager,
        protected StorageManager $storageManager,
        protected TechnologyManager $technologyManager,
        protected TrainingManager $trainingManager,
        protected UpgradeManager $upgradeManager
    ) {
    }

    /**
     * Play the turn.
     */
    public function play(User $bot)
    {
        $this->bot = $bot;

        $this->joinAlliance();
        $this->reply();
        $this->complete();

        app(MarketManager::class)->playBot($bot->fresh());
        app(ContractManager::class)->playBot($bot->fresh());
        app(MegastructureManager::class)->donateAsBot($bot->fresh());
        app(DesignManager::class)->playBot($bot->fresh());
        app(EspionageManager::class)->playBot($bot->fresh());

        $bot->refresh();

        $this->technology();

        $isSaving = $this->research() || $this->isSavingForSettlers();

        $planets = $bot->planets()->with('shield')->get()
            ->shuffle()
            ->sortByDesc(fn (Planet $planet) => $planet->id == $bot->capital_id)
            ->take(static::PLANETS_PER_TURN[$bot->bot_skill]);

        foreach ($planets as $planet) {
            $this->select($planet);
            $this->deliver($planet);
            $this->transmute($planet);

            // The settlers are more important than the buildings.
            $this->train($planet, $isSaving);

            if (! $isSaving) {
                $this->build($planet);
                $this->upgrade($planet);
            }

            if (! $this->expand($planet)) {
                $this->attack($planet);
            }
        }

        if ($bot->current_id != $bot->capital_id) {
            $bot->update(['current_id' => $bot->capital_id]);
        }
    }

    /**
     * Select the planet. All parts have to use the same user, otherwise the
     * energy would be spent twice.
     */
    protected function select(Planet $planet)
    {
        $planet->setRelation('user', $this->bot);

        $this->bot->update(['current_id' => $planet->id]);
        $this->bot->setRelation('current', $planet);

        if ($planet->id == $this->bot->capital_id) {
            $this->bot->setRelation('capital', $planet);
        }
    }

    /**
     * Accept the first invitation of an alliance.
     */
    protected function joinAlliance()
    {
        if ($this->bot->alliance_id || ! config('game.bot.can_join_alliance')) {
            return;
        }

        $request = AllianceRequest::where('user_id', $this->bot->id)
            ->where('is_invitation', true)
            ->orderBy('id')
            ->first();

        if (! $request) {
            return;
        }

        try {
            app(AllianceManager::class)->join($this->bot, $request->alliance);
        } catch (ValidationException $e) {
            // The alliance is full.
            app(AllianceManager::class)->reject($request);
        }

        $this->bot->refresh();
    }

    /**
     * Answer the players.
     */
    protected function reply()
    {
        $replies = trans('messages.bot.replies');

        if (! config('game.bot.can_reply') || ! is_array($replies)) {
            return;
        }

        $senders = $this->bot->messages()
            ->where('created_at', '>=', Carbon::now()->subDays(3))
            ->whereHas('sender', fn ($query) => $query->where('is_bot', false))
            ->toBase()
            ->selectRaw('sender_id, max(id) as last_id')
            ->groupBy('sender_id')
            ->limit(20)
            ->pluck('last_id', 'sender_id');

        foreach ($senders as $senderId => $lastId) {
            $sender = User::find($senderId);

            $hasReplied = Message::where('sender_id', $this->bot->id)
                ->where('recipient_id', $senderId)
                ->where('id', '>', $lastId)
                ->exists();

            if ($hasReplied || $sender->findByBlocked($this->bot)) {
                continue;
            }

            $message = Message::create([
                'sender_id' => $this->bot->id,
                'recipient_id' => $senderId,
                'message' => $replies[array_rand($replies)],
            ]);

            $sender->notify(new MessageSended($message->id, false));
        }
    }

    /**
     * Complete the missions and expeditions.
     */
    protected function complete()
    {
        foreach ($this->bot->findNotExpiredMissions() as $mission) {
            if ($mission->isCompletable()) {
                $this->missionManager->finish($mission);
            }
        }

        foreach ($this->bot->findNotExpiredExpeditions() as $expedition) {
            if ($expedition->isCompletable()) {
                $this->expeditionManager->finish($expedition);
            }
        }
    }

    /**
     * Research a technology if it is cheap enough for the bot.
     */
    protected function technology()
    {
        $state = $this->technologyManager->state($this->bot);

        if (! $state['is_enabled'] || $state['running'] || ! $this->isLucky(25 * $this->bot->bot_skill)) {
            return;
        }

        if (! $state['path'] && $state['can_choose']) {
            $this->technologyManager->choose($this->bot, static::PATHS[$this->bot->bot_behavior]);
            $this->bot->refresh();
        }

        $item = collect($this->technologyManager->available($this->bot))
            ->filter(fn ($item) => $this->bot->hasEnergy($item['cost'] * 4))
            ->sortBy('cost')
            ->first();

        if ($item) {
            $this->technologyManager->create($this->bot, $item['type']);
            $this->bot->refresh();
        }
    }

    /**
     * Research something new.
     *
     * @return bool Is the energy saved for the next research?
     */
    protected function research()
    {
        $units = $this->bot->findAvailableUnits()
            ->filter(fn (Unit $unit) => ! $unit->findResearchByUser($this->bot));

        if ($this->bot->bot_behavior === BotManager::BEHAVIOR_PEACEFUL) {
            $units = $units->where('type', Unit::TYPE_SETTLER);
        } else {
            // The bots do not know how to use the other special drones.
            $units = $units->whereIn('type', [Unit::TYPE_SETTLER, Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER]);
        }

        $resource = $this->bot->findAvailableResource();

        $next = $units
            ->when($resource && ! $resource->findResearchByUser($this->bot), fn ($items) => $items->toBase()->push($resource))
            ->sortBy('research_cost')
            ->first();

        if (! $next) {
            return false;
        }

        if ($this->bot->hasEnergy($next->research_cost)) {
            $this->researchManager->create($next);

            return false;
        }

        return $this->bot->hasEnergy($next->research_cost * 0.4) && $this->isLucky(60);
    }

    /**
     * Deliver the resources and units for the missions and expeditions.
     */
    protected function deliver(Planet $planet)
    {
        $grid = $this->findGrid($planet, Building::TYPE_TRADER);

        if (! $grid) {
            return;
        }

        $resources = $this->missing($this->bot->findNotExpiredMissions()->pluck('resources'), $this->bot->resources());
        $stocks = $planet->stocks()->with('resource')->get()->each->setRelation('planet', $planet);
        $transporter = Unit::findByType(Unit::TYPE_TRANSPORTER);

        if ($transporter) {
            $this->technologyManager->tune($this->bot, $transporter);
        }

        foreach ($stocks as $stock) {
            $quantity = min($resources->get($stock->resource_id, 0), (int) $stock->quantity);
            $items = $stock->newCollection([$stock->resource]);

            if ($planet->isCapital()) {
                if ($quantity > 0) {
                    $this->bot->load('resources');
                    $this->movementManager->createCapitalTrade($items, new Collection([$stock->resource_id => $quantity]));
                }

                continue;
            }

            if (! $transporter || ! $transporter->capacity) {
                continue;
            }

            $count = (int) $planet->populations()->where('unit_id', $transporter->id)->value('quantity');
            $quantity = min($quantity, $count * $transporter->capacity);

            if ($quantity > 0) {
                $this->movementManager->createTrade(
                    $grid->building, $transporter, $items, (int) ceil($quantity / $transporter->capacity), new Collection([$stock->resource_id => $quantity])
                );
            }
        }

        if (! $planet->isCapital()) {
            return;
        }

        $units = $this->missing($this->bot->findNotExpiredExpeditions()->pluck('units'), $this->bot->units());

        foreach ($planet->populations()->with('unit')->get() as $population) {
            $quantity = min($units->get($population->unit_id, 0), $population->quantity);

            if ($quantity > 0) {
                $this->bot->load('units');
                $this->movementManager->createCapitalPatrol(
                    $population->newCollection([$population->unit]), new Collection([$population->unit_id => $quantity])
                );
            }
        }
    }

    /**
     * Get the quantities which are missing in the mothership.
     *
     * @return Collection
     */
    protected function missing(Collection $groups, $relation)
    {
        $owned = $relation->get()->pluck('pivot.quantity', 'id');

        return $groups->flatten(1)
            ->groupBy('id')
            ->map(fn ($items, $id) => max(0, $items->sum('pivot.quantity') - $owned->get($id, 0)));
    }

    /**
     * Make energy from the remaining resources.
     */
    protected function transmute(Planet $planet)
    {
        if (! $this->findGrid($planet, Building::TYPE_PRODUCER)) {
            return;
        }

        $researched = $this->bot->findResearchedResources()->modelKeys();
        $factor = $this->technologyManager->factor($this->bot, TechnologyManager::REFINERY);

        foreach ($planet->stocks()->with('resource')->get() as $stock) {
            $quantity = (int) $stock->setRelation('planet', $planet)->quantity;

            if ($quantity > 0 && in_array($stock->resource_id, $researched)) {
                $this->bot->incrementEnergy(round($quantity * $stock->resource->efficiency * $factor));
                $stock->decrementQuantity($quantity);
            }
        }
    }

    /**
     * Use the empty grids.
     */
    protected function build(Planet $planet)
    {
        $grids = $planet->grids()
            ->whereNull('building_id')
            ->whereDoesntHave('construction')
            ->orderByDesc('type')
            ->limit(static::CONSTRUCTIONS_PER_TURN[$this->bot->bot_skill])
            ->get();

        foreach ($grids as $grid) {
            $building = $this->botManager->chooseBuilding(
                $grid->setRelation('planet', $planet), $this->bot->bot_behavior
            );

            if ($building && $this->bot->hasEnergy($building->construction_cost)) {
                $this->constructionManager->create($grid, $building);
            }
        }
    }

    /**
     * Upgrade the cheapest buildings.
     */
    protected function upgrade(Planet $planet)
    {
        $limit = static::CONSTRUCTIONS_PER_TURN[$this->bot->bot_skill] - $planet->upgrades()->count();

        if ($limit < 1) {
            return;
        }

        $planet->grids()
            ->with('building')
            ->whereNotNull('building_id')
            ->whereDoesntHave('upgrade')
            ->get()
            ->map(fn (Grid $grid) => [
                'grid' => $grid->setRelation('planet', $planet),
                'cost' => $grid->upgradeBuilding()?->construction_cost,
            ])
            ->whereNotNull('cost')
            ->sortBy('cost')
            ->take($limit)
            ->each(function ($item) {
                if ($this->bot->hasEnergy($item['cost'])) {
                    $this->upgradeManager->create($item['grid']);
                }
            });
    }

    /**
     * Is the energy saved for the settlers?
     *
     * @return bool
     */
    protected function isSavingForSettlers()
    {
        $settler = Unit::findByType(Unit::TYPE_SETTLER);

        return $settler
            && $this->bot->hasUnit($settler)
            && $this->canExpand()
            && $this->bot->hasEnergy(config('game.planet.settler_count') * $settler->train_cost * 0.4)
            && $this->isLucky(60);
    }

    /**
     * Train new units.
     *
     * @param bool $onlySettlers
     */
    protected function train(Planet $planet, $onlySettlers = false)
    {
        $grids = $planet->grids()
            ->whereHas('building', fn ($query) => $query->where('type', Building::TYPE_TRAINER))
            ->whereDoesntHave('training')
            ->get();

        foreach ($grids as $grid) {
            $units = $grid->setRelation('planet', $planet)->trainingUnits()->where('pivot.is_researched', true);
            [$unit, $limit, $share] = $this->chooseUnit($planet, $units);

            if (! $unit || ($onlySettlers && $unit->type !== Unit::TYPE_SETTLER)) {
                continue;
            }

            $quantity = (int) min(
                $limit,
                floor($this->bot->energy * $share / max(1, $unit->train_cost)),
                floor($planet->free_supply / max(1, $unit->supply))
            );

            if ($quantity > 0) {
                $this->trainingManager->create($grid, $unit, $quantity);
            }
        }
    }

    /**
     * Choose the unit, the maximum quantity and the share of the energy.
     *
     * @return array
     */
    protected function chooseUnit(Planet $planet, $units)
    {
        $populations = $planet->populations()->pluck('quantity', 'unit_id');

        $settler = $units->firstWhere('type', Unit::TYPE_SETTLER);
        $count = config('game.planet.settler_count') - ($settler ? $populations->get($settler->id, 0) : 0);

        if ($settler && $this->canExpand() && $count > 0 && $this->bot->hasEnergy($count * $settler->train_cost)) {
            return [$settler, $count, 1];
        }

        if ($planet->isCapital()) {
            $scout = $units->firstWhere('type', Unit::TYPE_SCOUT);
            $missing = $this->missing($this->bot->findNotExpiredExpeditions()->pluck('units'), $this->bot->units());
            $count = $scout ? $missing->get($scout->id, 0) - $populations->get($scout->id, 0) : 0;

            if ($count > 0 && $this->isLucky(50)) {
                return [$scout, $count, static::TRAINING_SHARE[$this->bot->bot_behavior]];
            }
        } else {
            $transporter = $units->firstWhere('type', Unit::TYPE_TRANSPORTER);
            $count = static::TRANSPORTER_COUNT - ($transporter ? $populations->get($transporter->id, 0) : 0);

            if ($transporter && $count > 0) {
                return [$transporter, $count, 1];
            }
        }

        $fighters = $units->whereIn('type', $this->bot->bot_behavior === BotManager::BEHAVIOR_AGGRESSIVE
            ? [Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER]
            : [Unit::TYPE_FIGHTER]);

        return [
            $fighters->isEmpty() ? null : $fighters->random(),
            50 * $this->bot->bot_skill,
            static::TRAINING_SHARE[$this->bot->bot_behavior],
        ];
    }

    /**
     * Can the bot get a further planet?
     *
     * @return bool
     */
    protected function canExpand()
    {
        $count = $this->bot->planets()->count()
            + $this->bot->movements()->where('type', Movement::TYPE_OCCUPY)->count();

        return $count < static::MAX_PLANETS[$this->bot->bot_skill];
    }

    /**
     * Occupy a free planet.
     *
     * @return bool
     */
    protected function expand(Planet $planet)
    {
        $settler = Unit::findByType(Unit::TYPE_SETTLER);

        if (! $settler || ! $this->canExpand() || ! $this->storageManager->hasPopulation($planet, $settler, config('game.planet.settler_count'))) {
            return false;
        }

        $resourceIds = $this->bot->findResearchedResources()->modelKeys();

        // The planets near the capital do not raise the prices.
        $target = $this->findNearest($this->bot->capital, function ($query) use ($resourceIds) {
            $query->whereNull('user_id')
                ->whereDoesntHave('enemy')
                ->whereIn('resource_id', $resourceIds)
                ->whereDoesntHave('incomingMovements', fn ($query) => $query->where('user_id', $this->bot->id));
        })->first(fn (Planet $target) => $this->bot->canOccupy($target));

        if (! $target) {
            return false;
        }

        $this->movementManager->createOccupy($target, $settler);

        return true;
    }

    /**
     * Attack a planet which is weak enough.
     */
    protected function attack(Planet $planet)
    {
        $boss = $this->findBoss();

        if (! $boss && ! $this->isLucky(static::ATTACK_CHANCE[$this->bot->bot_behavior])) {
            return;
        }

        // A few units protect the own planet.
        $share = $this->bot->bot_behavior === BotManager::BEHAVIOR_AGGRESSIVE ? 0.8 : 0.5;

        $quantities = $planet->populations()->with('unit')->get()
            ->whereIn('unit.type', [Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER])
            ->mapWithKeys(fn (Population $population) => [$population->unit_id => (int) floor($population->quantity * $share)])
            ->filter()
            ->toBase();

        if ($quantities->sum() < 10) {
            return;
        }

        $units = $this->technologyManager->tune(
            $this->bot, Unit::findAllByIdsAndTypes($quantities->keys(), [Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER])
        );

        if ($boss) {
            $this->movementManager->createAttack($boss->planet, $units, $quantities);

            return;
        }

        $attack = $units->sum(fn (Unit $unit) => $unit->attack * $quantities->get($unit->id));

        $target = $this->findNearest($planet, function ($query) {
            $query->whereNotNull('user_id')
                ->where('user_id', '!=', $this->bot->id)
                ->whereDoesntHave('shield', fn ($query) => $query->where('ended_at', '>', Carbon::now()));
        })->take(10)->shuffle()->first(function (Planet $target) use ($attack) {
            return $this->isAllowedTarget($target->user) && $attack > $this->defense($target) * 1.3;
        });

        if ($target) {
            $this->movementManager->createAttack($target, $units, $quantities);
        }
    }

    /**
     * Find the boss of the alliance or a nest of the swarm near a member. One fleet at the same time is enough.
     *
     * @return Enemy|null
     */
    protected function findBoss()
    {
        if (! $this->bot->alliance_id || ! config('game.bot.can_fight_boss')) {
            return null;
        }

        return Enemy::where(fn ($query) => $query
            ->where('alliance_id', $this->bot->alliance_id)
            ->orWhereIn('user_id', User::where('alliance_id', $this->bot->alliance_id)->select('id')))
            ->whereNotIn('type', [Enemy::TYPE_PIRATE, Enemy::TYPE_CAMPAIGN, Enemy::TYPE_TITAN])
            ->where('expires_at', '>', Carbon::now())
            ->orderBy('type')
            ->orderBy('id')
            ->get()
            ->first(fn (Enemy $enemy) => ! Movement::where('enemy_id', $enemy->id)->where('user_id', $this->bot->id)->exists());
    }

    /**
     * Is it fair to attack the player?
     *
     * @return bool
     */
    protected function isAllowedTarget(User $user)
    {
        if ($this->bot->isAlliedWith($user)) {
            return false;
        }

        if ($user->is_bot) {
            return true;
        }

        if (! config('game.bot.can_attack') || $user->isOnVacation() || app(FairnessManager::class)->isNewcomer($user) || $user->level * 2 < $this->bot->level) {
            return false;
        }

        // All bots together attack a player only once in this time.
        return ! BattleLog::where('defender_id', $user->id)
            ->where('created_at', '>=', Carbon::now()->subSeconds(config('game.bot.attack_cooldown')))
            ->whereHas('attacker', fn ($query) => $query->where('is_bot', true))
            ->exists()
            && ! Movement::where('type', Movement::TYPE_ATTACK)
                ->whereHas('end', fn ($query) => $query->where('user_id', $user->id))
                ->whereHas('user', fn ($query) => $query->where('is_bot', true))
                ->exists();
    }

    /**
     * Get the defense of the planet like the battle does it.
     *
     * @return int
     */
    protected function defense(Planet $planet)
    {
        $modifiers = ['defense_bonus' => $planet->defense_bonus];

        $populations = $planet->populations()->with('unit')->get();
        $this->technologyManager->tune($planet->user, $populations->pluck('unit'));

        $defense = $populations
            ->sum(fn (Population $population) => $population->unit->applyModifiers($modifiers)->defense * $population->quantity);

        if ($planet->isCapital()) {
            $defense += $this->technologyManager->tune($planet->user, $planet->user->units)->sum(fn (Unit $unit) => $unit->defense * $unit->pivot->quantity);
        }

        return $defense + $planet->grids()->with('building')->whereNotNull('building_id')->get()
            ->sum(fn (Grid $grid) => $grid->building->applyModifiers($modifiers + ['level' => $grid->level])->defense);
    }

    /**
     * Find the nearest planets.
     *
     * @return Collection
     */
    protected function findNearest(Planet $center, callable $filter)
    {
        for ($radius = 512; $radius <= static::SEARCH_RADIUS; $radius *= 2) {
            $planets = Planet::inBounds(new Bounds(
                $center->x - $radius, $center->y - $radius, $center->x + $radius, $center->y + $radius
            ))->tap($filter)->limit(200)->get();

            if ($planets->isNotEmpty()) {
                return $planets->sortBy(fn (Planet $planet) => $planet->travelTimeTo($center))->values();
            }
        }

        return new Collection();
    }

    /**
     * Find the grid with the building.
     *
     * @return Grid|null
     */
    protected function findGrid(Planet $planet, $type)
    {
        $grid = $planet->grids()
            ->whereHas('building', fn ($query) => $query->where('type', $type))
            ->first();

        $grid?->building->applyModifiers(['level' => $grid->level]);

        return $grid;
    }

    /**
     * Decide by chance.
     *
     * @return bool
     */
    protected function isLucky($percent)
    {
        return mt_rand(1, 100) <= $percent;
    }
}
