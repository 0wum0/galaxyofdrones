<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Models\Building;
use App\Models\Grid;
use App\Models\MarketOffer;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Population;
use App\Models\QueueItem;
use App\Models\Resource;
use App\Models\Stock;
use App\Models\Training;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The work of the officers. They use the same managers and pay the same price
 * as the player, only nobody has to be there. The user is locked and signed in.
 */
class OfficerJobs
{
    const RESOURCE = 'resource';

    /**
     * So many things in one round.
     */
    const LIMIT = 10;

    /**
     * A smaller offer of resources is not worth it.
     */
    const MIN_OFFER = 100;

    /**
     * A planet above this share gets help, afterwards it is half as full.
     */
    const FULL_SHARE = 0.8;

    public function __construct(
        protected ExpeditionManager $expeditionManager,
        protected MarketManager $marketManager,
        protected MissionManager $missionManager,
        protected MovementManager $movementManager,
        protected QueueManager $queueManager,
        protected ResearchManager $researchManager,
        protected StorageManager $storageManager,
        protected TechnologyManager $technologyManager,
        protected TrainingManager $trainingManager,
        protected UpgradeManager $upgradeManager
    ) {
    }

    /**
     * Upgrade the buildings in the order of the player, the lowest level first.
     * If the energy is not enough for the next one, it is saved for it.
     *
     * @return int
     */
    public function build(User $user, array $settings)
    {
        $planets = $user->planets()->get()->keyBy('id')->each->setRelation('user', $user);
        $grids = Grid::with('building')
            ->whereIn('planet_id', $planets->keys())
            ->whereNotNull('building_id')
            ->doesntHave('upgrade')
            // The player has other plans there.
            ->whereNotIn('id', QueueItem::whereNull('unit_id')->select('grid_id'))
            ->get();

        $order = app(OfficerSettings::class)
            ->wanted($grids->pluck('building_id')->unique()->sort()->map(fn ($id) => (string) $id)->values()->all(), $settings)
            ->flip();
        $changed = collect();
        $count = 0;

        $grids = $grids->filter(fn (Grid $grid) => $order->has((string) $grid->building_id))
            ->sortBy(fn (Grid $grid) => [$order[(string) $grid->building_id], $grid->level, $grid->id]);

        foreach ($grids as $grid) {
            $grid->setRelation('planet', $planets->get($grid->planet_id));
            $building = $grid->upgradeBuilding();

            if (! $building) {
                continue;
            }

            if ($count >= static::LIMIT || ! $this->canPay($user, $building->construction_cost, $settings)) {
                break;
            }

            $this->upgradeManager->create($grid);
            $changed->push($grid->planet_id);
            $count++;
        }

        $changed->unique()->each(fn ($id) => event(new PlanetUpdated($id)));

        return $count;
    }

    /**
     * Build the drones which are missing.
     *
     * @return int
     */
    public function yard(User $user, array $settings)
    {
        $units = Unit::whereKey(array_keys($settings['targets']))->orderBy('sort_order')->get()
            ->filter(fn (Unit $unit) => $user->hasUnit($unit));
        $missing = $units->mapWithKeys(fn (Unit $unit) => [
            $unit->id => $settings['targets'][$unit->id] - $this->owned($user, $unit),
        ])->filter(fn ($quantity) => $quantity > 0);

        if ($missing->isEmpty()) {
            return 0;
        }

        $planets = $user->planets()->get()->keyBy('id')->each->setRelation('user', $user);
        $grids = Grid::with('building')
            ->whereIn('planet_id', $planets->keys())
            ->whereHas('building', fn ($query) => $query->where('type', Building::TYPE_TRAINER))
            ->doesntHave('training')
            ->whereNotIn('id', QueueItem::whereNotNull('unit_id')->select('grid_id'))
            ->get()
            ->each(fn (Grid $grid) => $grid->setRelation('planet', $planets->get($grid->planet_id)))
            ->sortByDesc(fn (Grid $grid) => $grid->planet->free_supply);
        $built = 0;

        foreach ($grids as $grid) {
            foreach ($missing as $id => $quantity) {
                // The price depends on the factory.
                $unit = $this->queueManager->unit($grid, Unit::find($id));
                $quantity = (int) min(
                    $quantity,
                    floor($grid->planet->free_supply / max(1, $unit->supply)),
                    floor(max(0, $user->energy - $settings['keep']) / max(1, $unit->train_cost))
                );

                if ($quantity < 1) {
                    continue;
                }

                $this->trainingManager->create($grid, $unit, $quantity);
                event(new PlanetUpdated($grid->planet_id));

                $built += $quantity;
                $missing[$id] -= $quantity;
                $missing = $missing->filter(fn ($quantity) => $quantity > 0);

                break;
            }
        }

        return $built;
    }

    /**
     * Count the drones on the planets, on the mothership, in space and in the factories.
     *
     * @return int
     */
    public function owned(User $user, Unit $unit)
    {
        $planets = $user->planets()->select('id');
        $grids = Grid::whereIn('planet_id', $planets)->select('id');

        return (int) Population::whereIn('planet_id', $planets)->where('unit_id', $unit->id)->sum('quantity')
            + (int) $user->units()->where('unit_id', $unit->id)->first()?->pivot->quantity
            + (int) Movement::where('user_id', $user->id)
                // The freighters of the trade guild belong to somebody else.
                ->where(fn ($query) => $query->where('type', '!=', Movement::TYPE_DELIVERY)->orDoesntHave('resources'))
                ->whereHas('units', fn ($query) => $query->where('units.id', $unit->id))
                ->with('units')->get()
                ->sum(fn (Movement $movement) => $movement->units->firstWhere('id', $unit->id)->pivot->quantity)
            + (int) Training::whereIn('grid_id', $grids)->where('unit_id', $unit->id)->sum('quantity')
            + (int) QueueItem::whereIn('grid_id', $grids)->where('unit_id', $unit->id)->sum('quantity');
    }

    /**
     * Start the next researches of the list. The laboratory can research one
     * technology, but a resource and drones at the same time.
     *
     * @return int
     */
    public function research(User $user, array $settings)
    {
        $resource = $user->findAvailableResource();
        $units = $user->findAvailableUnits()->keyBy(fn (Unit $unit) => "unit-{$unit->id}");
        $technologies = collect($this->technologyManager->available($user))->keyBy(fn ($item) => "tech-{$item['type']}");
        $keys = collect($resource ? [static::RESOURCE] : [])->concat($units->keys())->concat($technologies->keys())->all();
        $count = 0;

        foreach (app(OfficerSettings::class)->wanted($keys, $settings) as $key) {
            if ($technology = $technologies->get($key)) {
                if ($count && ! collect($this->technologyManager->available($user))->contains('type', $technology['type'])) {
                    continue;
                }

                if (! $this->canPay($user, $technology['cost'], $settings)) {
                    break;
                }

                $this->technologyManager->create($user, $technology['type']);
                // The manager has paid with its own copy of the player.
                $user->refresh();
                $count++;

                continue;
            }

            $item = $key === static::RESOURCE ? $resource : $units->get($key);

            if ($item->findResearchByUser($user)) {
                continue;
            }

            $item->researchFactor = $this->technologyManager->saving($user, TechnologyManager::LABORATORY);

            // The page shows the price without the technology.
            if (! $this->canPay($user, max($item->research_cost, $item->getResearchCostAttribute()), $settings)) {
                break;
            }

            $this->researchManager->create($item);
            $count++;
        }

        return $count;
    }

    /**
     * Complete the missions and expeditions, the oldest first.
     *
     * @return int
     */
    public function mission(User $user, array $settings)
    {
        $count = 0;

        foreach ([
            'missions' => [fn () => $user->findNotExpiredMissions(), $this->missionManager],
            'expeditions' => [fn () => $user->findNotExpiredExpeditions(), $this->expeditionManager],
        ] as $kind => [$find, $manager]) {
            foreach ($settings[$kind] ? $find() : [] as $item) {
                if ($item->setRelation('user', $user)->isCompletable()) {
                    $manager->finish($item);
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Buy and sell for the prices of the player.
     *
     * @return int
     */
    public function market(User $user, array $settings)
    {
        $count = 0;

        if (! config('game.market.is_enabled')) {
            return 0;
        }

        foreach ($settings['rules'] as $rule) {
            [$kind, $id] = explode('-', $rule['item']);
            $item = $kind === 'unit' ? Unit::find($id) : Resource::find($id);

            if (! $item || $this->marketManager->value($item) <= 0) {
                continue;
            }

            try {
                $count += $rule['side'] === 'buy'
                    ? $this->buy($user, $kind, $item, $rule, $settings)
                    : $this->sell($user, $kind, $item, $rule);
            } catch (ValidationException $e) {
                // Somebody was faster.
            }
        }

        return $count;
    }

    /**
     * Buy the cheapest offers until there is enough.
     */
    protected function buy(User $user, $kind, $item, array $rule, array $settings)
    {
        $coming = Movement::where('user_id', $user->id)->where('type', Movement::TYPE_DELIVERY)->with('resources', 'units')->get()
            ->sum(function (Movement $movement) use ($kind, $item) {
                $items = $kind === 'unit' ? ($movement->resources->isEmpty() ? $movement->units : collect()) : $movement->resources;

                return (int) $items->firstWhere('id', $item->id)?->pivot->quantity;
            });
        $missing = $rule['quantity'] - $coming
            - ($kind === 'unit' ? $this->owned($user, $item) - $coming : $this->storageManager->available($user, $item));
        $price = $this->marketManager->value($item) * $rule['percent'] / 100;
        $count = 0;

        $offers = $missing <= 0 ? [] : MarketOffer::open()
            ->where("{$kind}_id", $item->id)
            ->where('user_id', '!=', $user->id)
            ->where('quantity', '<=', $missing)
            ->whereRaw('price <= quantity * ?', [$price])
            ->orderByRaw('price / quantity')
            ->limit(50)
            ->get();

        foreach ($offers as $offer) {
            if ($count >= static::LIMIT) {
                break;
            }

            if ($offer->quantity > $missing || ! $this->canPay($user, $offer->price, $settings)) {
                continue;
            }

            $this->marketManager->buy($user, $offer->id);
            // The manager has paid with its own copy of the player.
            $user->refresh();
            $missing -= $offer->quantity;
            $count++;
        }

        return $count;
    }

    /**
     * Offer what is too much, but only once at the same time.
     */
    protected function sell(User $user, $kind, $item, array $rule)
    {
        $own = MarketOffer::where('user_id', $user->id);
        $quantity = $this->storageManager->available($user, $item) - $rule['quantity'];

        if ($quantity < ($kind === 'unit' ? 1 : static::MIN_OFFER)
            || (clone $own)->where("{$kind}_id", $item->id)->exists()
            || $own->count() >= $this->marketManager->offerLimit($user)) {
            return 0;
        }

        $quantity = min(OfficerSettings::MAX_QUANTITY, $quantity);
        [$min, $max] = $this->marketManager->priceRange($item, $quantity);
        $price = (int) round($this->marketManager->value($item) * $quantity * $rule['percent'] / 100);

        $this->marketManager->create($user, $item, $quantity, max($min, min($max, $price)));
        $user->refresh();

        return 1;
    }

    /**
     * Bring the resources to where they are missing.
     *
     * @return int
     */
    public function supply(User $user, array $settings)
    {
        $planets = $user->planets()->with(['grids.building', 'populations'])->orderBy('id')->get()->each->setRelation('user', $user);
        $capital = $planets->firstWhere('id', $user->capital_id);

        if (! $capital) {
            return 0;
        }

        return ($settings['missions'] ? $this->supplyMissions($user, $planets, $capital) : 0)
            + ($settings['relief'] ? $this->relieve($user, $planets) : 0);
    }

    /**
     * Collect what the missions need.
     */
    protected function supplyMissions(User $user, Collection $planets, Planet $capital)
    {
        $needed = $user->findNotExpiredMissions()->flatMap->resources->groupBy('id')
            ->map(fn ($resources) => $resources->sum('pivot.quantity'));

        if ($needed->isEmpty()) {
            return 0;
        }

        $quantities = $this->storageManager->resourceQuantities($user);
        $coming = $this->coming($user, $capital);
        $missing = $needed
            ->map(fn ($quantity, $id) => (int) ($quantity - $quantities['storage']->get($id, 0) - $quantities['planet']->get($id, 0) - $coming->get($id, 0)))
            ->filter(fn ($quantity) => $quantity > 0);
        $sent = 0;

        foreach ($planets->where('id', '!=', $capital->id) as $planet) {
            if ($missing->isEmpty()) {
                break;
            }

            $wanted = $this->stocks($planet)->pluck('quantity', 'resource_id')
                ->map(fn ($quantity, $id) => (int) min($quantity, $missing->get($id, 0)));

            // Without a trade office they land on the capital, which needs space.
            $loaded = $this->hasBuilding($planet, Building::TYPE_TRADER)
                ? $this->ship($planet, $user, $wanted)
                : $this->ship($planet, $user, $wanted, $capital);

            $sent += $loaded->sum();
            $missing = $missing->map(fn ($quantity, $id) => $quantity - $loaded->get($id, 0))->filter(fn ($quantity) => $quantity > 0);
        }

        return $sent;
    }

    /**
     * A full planet without a power plant helps one which can use the resources.
     */
    protected function relieve(User $user, Collection $planets)
    {
        [$plants, $others] = $planets->partition(fn (Planet $planet) => $this->hasBuilding($planet, Building::TYPE_PRODUCER));
        $sent = 0;

        foreach ($plants->isEmpty() ? [] : $others as $planet) {
            $used = $planet->used_capacity;

            if ($planet->id == $user->capital_id || ! $planet->capacity || $used < $planet->capacity * static::FULL_SHARE) {
                continue;
            }

            $target = $plants->sortByDesc(fn (Planet $plant) => $this->space($user, $plant))->first();
            $wanted = $this->stocks($planet)->pluck('quantity', 'resource_id')->map(fn ($quantity) => (int) floor($quantity / 2));

            $sent += $this->ship($planet, $user, $wanted, $target)->sum();
        }

        return $sent;
    }

    /**
     * Bring the resources of the planet to the mothership.
     *
     * @return int
     */
    public function rescue(Planet $planet, User $user)
    {
        return $this->ship($planet, $user, $this->stocks($planet)->pluck('quantity', 'resource_id')->map(fn ($quantity) => (int) $quantity))->sum();
    }

    /**
     * Send the resources to the mothership or to an own planet, as much as the
     * freighters can carry. The next flight starts when the last one is back.
     *
     * @param Collection $quantities the resource id => the quantity
     *
     * @return Collection what is on board
     */
    public function ship(Planet $planet, User $user, Collection $quantities, ?Planet $target = null)
    {
        $user->setRelation('current', $planet);
        $quantities = $quantities->filter(fn ($quantity) => $quantity > 0)->sortDesc();

        if ($quantities->isEmpty()) {
            return collect();
        }

        // The mothership stands above the capital, so nobody has to fly.
        if ($planet->id == $user->capital_id && ! $target) {
            $user->setRelation('capital', $planet);
            $user->unsetRelation('resources');

            $this->movementManager->createCapitalTrade(Resource::findMany($quantities->keys()), $quantities);

            return $quantities;
        }

        $office = $target ? null : $this->grid($planet, Building::TYPE_TRADER);

        if ((! $target && ! $office) || $this->flying($planet, $user)) {
            return collect();
        }

        [$transporter, $count] = $this->transporter($planet, $user);

        if (! $transporter) {
            return collect();
        }

        $space = (int) floor($count * $transporter->capacity);

        if ($target) {
            $space = min($space, $this->space($user, $target));
        }

        $loaded = collect();

        foreach ($quantities as $id => $quantity) {
            $quantity = min($space, $quantity);
            $space -= $quantity;

            if ($quantity > 0) {
                $loaded->put($id, $quantity);
            }
        }

        if ($loaded->isEmpty()) {
            return $loaded;
        }

        $resources = Resource::findMany($loaded->keys());
        $ships = (int) ceil($loaded->sum() / $transporter->capacity);

        if ($target) {
            $this->movementManager->createTransport($target, $transporter, $resources, $ships, $loaded);
        } else {
            $office->setRelation('planet', $planet);
            $this->movementManager->createTrade($office->building->applyModifiers($office->modifiers()), $transporter, $resources, $ships, $loaded);
        }

        return $loaded;
    }

    /**
     * Count the flights with freighters from the planet and back.
     *
     * @return int
     */
    public function flying(Planet $planet, User $user)
    {
        if ($planet->id == $user->capital_id) {
            return 0;
        }

        return Movement::where('user_id', $user->id)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('start_id', $planet->id)->whereIn('type', [Movement::TYPE_TRADE, Movement::TYPE_TRANSPORT]))
                ->orWhere(fn ($query) => $query
                    ->where('end_id', $planet->id)
                    ->where('type', Movement::TYPE_SUPPORT)
                    ->whereHas('units', fn ($query) => $query->where('type', Unit::TYPE_TRANSPORTER))))
            ->count();
    }

    /**
     * @return Grid|null
     */
    public function grid(Planet $planet, $type)
    {
        return $planet->grids->filter(fn (Grid $grid) => $grid->building?->type == $type)->sortByDesc('level')->first();
    }

    /**
     * @return bool
     */
    public function hasBuilding(Planet $planet, $type)
    {
        return (bool) $this->grid($planet, $type);
    }

    /**
     * Choose the freighters which can carry the most.
     *
     * @return array
     */
    protected function transporter(Planet $planet, User $user)
    {
        $quantities = $planet->populations()->where('quantity', '>', 0)->pluck('quantity', 'unit_id');
        $units = Unit::where('type', Unit::TYPE_TRANSPORTER)->whereKey($quantities->keys())->get();
        $this->technologyManager->tune($user, $units);

        $unit = $units->filter(fn (Unit $unit) => $unit->capacity > 0)
            ->sortByDesc(fn (Unit $unit) => $quantities->get($unit->id) * $unit->capacity)
            ->first();

        return [$unit, $unit ? (int) $quantities->get($unit->id) : 0];
    }

    /**
     * Get the free space without what is already on the way.
     */
    protected function space(User $user, Planet $planet)
    {
        return max(0, (int) floor($planet->free_capacity - $this->coming($user, $planet, [Movement::TYPE_TRANSPORT])->sum()));
    }

    /**
     * Get the resources on the way to the planet, keyed by the resource id.
     */
    protected function coming(User $user, Planet $planet, array $types = [Movement::TYPE_TRANSPORT, Movement::TYPE_TRADE, Movement::TYPE_DELIVERY])
    {
        return Movement::where('user_id', $user->id)
            ->where('end_id', $planet->id)
            ->whereIn('type', $types)
            ->with('resources')
            ->get()
            ->flatMap->resources
            ->groupBy('id')
            ->map(fn ($resources) => $resources->sum('pivot.quantity'));
    }

    protected function stocks(Planet $planet)
    {
        return $planet->stocks()->get()->each(fn (Stock $stock) => $stock->setRelation('planet', $planet))->toBase();
    }

    protected function canPay(User $user, $cost, array $settings)
    {
        return $user->energy - $cost >= $settings['keep'];
    }
}
