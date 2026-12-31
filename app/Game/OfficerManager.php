<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Models\Building;
use App\Models\Grid;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Officer;
use App\Models\Planet;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * The officers do the daily work with the resources. They cost Solarion for
 * some days and follow the same rules as the player: the energy needs a power
 * plant and the way to the mothership a trade office with free freighters.
 * The season is fair for everybody, so they only work in the main game.
 */
class OfficerManager
{
    /**
     * Turns the resources into energy.
     */
    const ENERGY = 'energy';

    /**
     * Sends the resources to the mothership.
     */
    const CARGO = 'cargo';

    const TYPES = [
        self::ENERGY => ['image' => 'officer-energy', 'icon' => 'fa-bolt'],
        self::CARGO => ['image' => 'officer-cargo', 'icon' => 'fa-rocket'],
    ];

    /**
     * The days => the Solarion.
     */
    const PRICES = [1 => 1, 3 => 3, 7 => 6, 14 => 10, 30 => 18];

    const DEFAULT_PERCENT = 50;

    /**
     * So many players in one run, the others follow a minute later.
     */
    const LIMIT = 100;

    public function __construct(
        protected Auth $auth,
        protected MovementManager $movementManager,
        protected StorageManager $storageManager,
        protected TaskManager $taskManager,
        protected TechnologyManager $technologyManager
    ) {
    }

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return config('game.officer.is_enabled') && ! Universe::isSeason();
    }

    /**
     * @return int
     */
    public static function price($days)
    {
        return max(1, (int) round(static::PRICES[$days] * config('game.officer.price_factor')));
    }

    /**
     * Get everything for the window.
     *
     * @return array
     */
    public function state(User $user)
    {
        $user = $user->fresh();
        $officers = $this->officers($user);
        $transporters = Unit::where('type', Unit::TYPE_TRANSPORTER)->pluck('id');
        $planets = $user->planets()->with(['grids.building', 'populations'])->orderBy('name')->get();

        return [
            'solarion' => (int) $user->solarion,
            'offers' => collect(static::PRICES)->map(fn ($price, $days) => [
                'days' => $days, 'price' => static::price($days),
            ])->values(),
            'officers' => collect(static::TYPES)->map(fn ($values, $type) => [
                'type' => $type,
                'image' => NewsManager::image($values['image']),
                'percent' => $officers->get($type)?->percent ?? static::DEFAULT_PERCENT,
                'total' => $officers->get($type)?->total ?? 0,
                'is_active' => (bool) $officers->get($type)?->isActive(),
                'expires_at' => $officers->get($type)?->isActive() ? $officers->get($type)->expires_at->toDateTimeString() : null,
            ])->values(),
            'planets' => $planets->map(fn (Planet $planet) => [
                'id' => $planet->id,
                'name' => $planet->display_name,
                'resource_id' => $planet->resource_id,
                'is_capital' => $planet->id == $user->capital_id,
                static::ENERGY => $this->hasBuilding($planet, Building::TYPE_PRODUCER),
                static::CARGO => $this->hasBuilding($planet, Building::TYPE_TRADER),
                'has_freighters' => $planet->id == $user->capital_id
                    || $planet->populations->whereIn('unit_id', $transporters)->sum('quantity') > 0
                    || $this->flying($planet, $user) > 0,
            ]),
        ];
    }

    /**
     * Hire an officer or let the officer stay longer.
     *
     * @param int         $price     the price which the player has seen
     * @param string|null $expiresAt the end which the player has seen, so two fast taps only pay once
     */
    public function hire(User $user, $type, $days, $price, $expiresAt = null)
    {
        $this->check($type);
        abort_unless(isset(static::PRICES[$days]), 404);
        abort_unless(static::price($days) === (int) $price, 409);

        DB::transaction(function () use ($user, $type, $days, $price, $expiresAt) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $officers = $this->officers($user);
            $officer = $officers->get($type) ?: new Officer([
                'user_id' => $user->id, 'type' => $type, 'percent' => static::DEFAULT_PERCENT,
            ]);
            $isActive = $officer->isActive();

            abort_unless(($isActive ? $officer->expires_at->toDateTimeString() : null) === ($expiresAt ?: null), 409);

            if (! $user->hasSolarion($price)) {
                throw new HttpException(402);
            }

            $user->decrementSolarion($price);

            $officer->fill([
                'expires_at' => ($isActive ? $officer->expires_at->copy() : Carbon::now())->addDays($days),
                'is_finished' => false,
            ]);

            if (! $isActive) {
                $officer->last_run_at = null;
                $this->share($user, $officer, $officer->percent ?: static::DEFAULT_PERCENT);
            }

            $officer->save();
        }, 3);

        event(new UserUpdated($user->id));
    }

    /**
     * Change the share of the resources.
     */
    public function update(User $user, $type, $percent)
    {
        $this->check($type);

        DB::transaction(function () use ($user, $type, $percent) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $officer = $this->officers($user)->get($type);

            abort_unless($officer?->isActive(), 404);

            if ($officer->percent !== (int) $percent) {
                $this->share($user, $officer, (int) $percent);
                $officer->save();
            }
        }, 3);
    }

    /**
     * Let all officers work.
     *
     * @return int
     */
    public function run()
    {
        if (! static::isEnabled()) {
            return 0;
        }

        $this->finish();

        $userIds = Officer::where('expires_at', '>', Carbon::now())
            ->where(fn ($query) => $query->whereNull('last_run_at')
                ->orWhere('last_run_at', '<=', Carbon::now()->subMinutes((int) config('game.officer.interval'))))
            ->orderBy('last_run_at')
            ->limit(static::LIMIT)
            ->pluck('user_id')
            ->unique();

        foreach ($userIds as $userId) {
            $this->work($userId);
        }

        return $userIds->count();
    }

    /**
     * Do the work on all planets of the player.
     */
    protected function work($userId)
    {
        $guard = $this->auth->guard();
        $previous = $guard->hasUser() ? $guard->user() : null;

        try {
            DB::transaction(function () use ($guard, $userId) {
                $user = User::whereKey($userId)->lockForUpdate()->first();
                $officers = $user ? $this->officers($user)->filter->isActive() : collect();

                if ($officers->isEmpty()) {
                    return;
                }

                // Nothing is produced on vacation, so the paid time waits, too.
                if (! $user->isOnVacation() && $user->is_enabled) {
                    // The managers of the game work with the current user.
                    $guard->setUser($user);

                    foreach ($user->planets()->with('grids.building')->orderBy('id')->get() as $planet) {
                        $this->workOn($planet->setRelation('user', $user), $user, $officers);
                    }
                } else {
                    foreach ($officers as $officer) {
                        $officer->expires_at = $officer->expires_at->copy()->addSeconds(
                            $officer->last_run_at ? (int) abs($officer->last_run_at->diffInSeconds(Carbon::now())) : 0
                        );
                    }
                }

                $officers->each->fill(['last_run_at' => Carbon::now()])->each->save();
            });
        } catch (Throwable $e) {
            report($e);

            // One problem must not stop the officers of the other players.
            Officer::where('user_id', $userId)->update(['last_run_at' => Carbon::now()]);
        } finally {
            if ($previous) {
                $guard->setUser($previous);
            } else {
                $guard->forgetUser();
            }
        }
    }

    /**
     * Every officer gets a share of the new resources. If the storage is full
     * there is nothing new, so they work with everything.
     */
    protected function workOn(Planet $planet, User $user, Collection $officers)
    {
        $energy = $this->hasBuilding($planet, Building::TYPE_PRODUCER) ? $officers->get(static::ENERGY) : null;
        $cargo = $this->hasBuilding($planet, Building::TYPE_TRADER) ? $officers->get(static::CARGO) : null;

        if (! $energy && ! $cargo) {
            return;
        }

        $isFull = $planet->free_capacity <= 0;
        $researched = $user->resources()->wherePivot('is_researched', true)->pluck('resources.id');
        $stocks = $planet->stocks()->with('resource')->get()->each->setRelation('planet', $planet);
        $transmuted = $gained = 0;

        foreach ($stocks as $stock) {
            $quantity = (int) $stock->quantity;
            $due = $cargo && ! $isFull ? min($quantity, $stock->officer_due) : 0;
            $new = max(0, $quantity - $due - ($isFull ? 0 : $stock->officer_kept));

            $taken = $energy && $researched->contains($stock->resource_id)
                ? (int) floor($new * $energy->percent / 100)
                : 0;

            if ($taken > 0) {
                $gained += (int) round(
                    $taken * $stock->resource->efficiency * $this->technologyManager->factor($user, TechnologyManager::REFINERY)
                );
                $transmuted += $taken;
                $stock->decrementQuantity($taken);
            }

            if ($cargo) {
                $due = min($quantity - $taken, $due + (int) floor($new * $cargo->percent / 100));
            }

            $stock->fill(['officer_due' => $due, 'officer_kept' => max(0, $quantity - $taken - $due)])->save();
        }

        if ($transmuted > 0) {
            $user->incrementEnergy($gained);
            $energy->total += $gained;
            $this->taskManager->track($user, TaskManager::TRANSMUTE, $transmuted);
        }

        $sent = $cargo ? $this->send($planet, $user, $stocks) : 0;

        if ($sent > 0) {
            $cargo->total += $sent;
        }

        if ($transmuted > 0) {
            event(new PlanetUpdated($planet->id));
        }

        if ($transmuted > 0 || ($sent > 0 && $planet->id == $user->capital_id)) {
            event(new UserUpdated($user->id));
        }
    }

    /**
     * Send what waits for the mothership, as much as the freighters can carry.
     *
     * @return int
     */
    protected function send(Planet $planet, User $user, Collection $stocks)
    {
        $user->setRelation('current', $planet);

        $due = $stocks->filter(fn (Stock $stock) => $stock->officer_due > 0)->sortByDesc('officer_due');

        if ($due->isEmpty()) {
            return 0;
        }

        // The mothership stands above the capital, so nobody has to fly.
        if ($planet->id == $user->capital_id) {
            $user->setRelation('capital', $planet);
            $user->unsetRelation('resources');
            $quantities = $due->pluck('officer_due', 'resource_id');

            $this->movementManager->createCapitalTrade($this->resources($due), $quantities);
            $this->load($due, $quantities);

            return (int) $quantities->sum();
        }

        // The next flight starts when the last one is back.
        if ($this->flying($planet, $user)) {
            return 0;
        }

        [$transporter, $count] = $this->transporter($planet, $user);

        if (! $transporter) {
            return 0;
        }

        $space = (int) floor($count * $transporter->capacity);
        $quantities = collect();

        foreach ($due as $stock) {
            $quantity = min($space, $stock->officer_due);
            $space -= $quantity;

            if ($quantity > 0) {
                $quantities->put($stock->resource_id, $quantity);
            }
        }

        if ($quantities->isEmpty()) {
            return 0;
        }

        $loaded = $due->whereIn('resource_id', $quantities->keys());
        $grid = $this->grid($planet, Building::TYPE_TRADER)->setRelation('planet', $planet);
        $building = $grid->building->applyModifiers($grid->modifiers());

        $this->movementManager->createTrade(
            $building, $transporter, $this->resources($loaded), (int) ceil($quantities->sum() / $transporter->capacity), $quantities
        );
        $this->load($loaded, $quantities);

        return (int) $quantities->sum();
    }

    /**
     * What is on board does not wait any more.
     */
    protected function load(Collection $stocks, Collection $quantities)
    {
        foreach ($stocks as $stock) {
            Stock::whereKey($stock->id)->update([
                'officer_due' => max(0, $stock->officer_due - $quantities->get($stock->resource_id)),
            ]);
        }
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection|\App\Models\Resource[]
     */
    protected function resources(Collection $stocks)
    {
        return (new Stock())->newCollection($stocks->pluck('resource')->all());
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
     * Count the freighters which are on the way to the mothership or back.
     *
     * @return int
     */
    protected function flying(Planet $planet, User $user)
    {
        if ($planet->id == $user->capital_id) {
            return 0;
        }

        return Movement::where('user_id', $user->id)
            ->where(fn ($query) => $query
                ->where(fn ($query) => $query->where('start_id', $planet->id)->where('type', Movement::TYPE_TRADE))
                ->orWhere(fn ($query) => $query
                    ->where('start_id', $user->capital_id)
                    ->where('end_id', $planet->id)
                    ->whereHas('units', fn ($query) => $query->where('type', Unit::TYPE_TRANSPORTER))))
            ->count();
    }

    /**
     * Tell the players that the time of their officer is over.
     */
    protected function finish()
    {
        $officers = Officer::with('user')
            ->where('is_finished', false)
            ->where('expires_at', '<=', Carbon::now())
            ->limit(static::LIMIT)
            ->get();

        foreach ($officers as $officer) {
            $officer->update(['is_finished' => true]);

            $message = Message::create([
                'recipient_id' => $officer->user_id,
                'message' => trans("messages.officer.finished.{$officer->type}", [
                    'total' => number_format($officer->total, 0, ',', '.'),
                ], $officer->user->preferredLocale()),
            ]);

            rescue(fn () => $officer->user->notify(new MessageSended($message->id, false)));
        }
    }

    /**
     * Two officers can never take more than everything. The new share is also
     * for what is already on the planets.
     */
    protected function share(User $user, Officer $officer, int $percent)
    {
        $officer->percent = $percent;

        $this->officers($user)
            ->filter(fn (Officer $other) => $other->type !== $officer->type && $other->isActive() && $other->percent > 100 - $percent)
            ->each->update(['percent' => 100 - $percent]);

        Stock::whereIn('planet_id', $user->planets()->select('id'))->update(['officer_kept' => 0, 'officer_due' => 0]);
    }

    protected function officers(User $user)
    {
        return Officer::where('user_id', $user->id)->get()->keyBy('type')->toBase();
    }

    protected function check($type)
    {
        abort_unless(static::isEnabled() && isset(static::TYPES[$type]), 404);
    }

    /**
     * @return Grid|null
     */
    protected function grid(Planet $planet, $type)
    {
        return $planet->grids->filter(fn (Grid $grid) => $grid->building?->type == $type)->sortByDesc('level')->first();
    }

    protected function hasBuilding(Planet $planet, $type)
    {
        return (bool) $this->grid($planet, $type);
    }
}
