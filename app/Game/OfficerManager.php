<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Models\Building;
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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * The officers do the daily work with the resources. They cost Solarion for
 * some days and follow the same rules as the player: the energy needs a power
 * plant, the freight free freighters and everything else enough energy.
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

    const BUILD = 'build';

    const YARD = 'yard';

    const GUARD = 'guard';

    const RESEARCH = 'research';

    const MISSION = 'mission';

    const MARKET = 'market';

    const SUPPLY = 'supply';

    const TYPES = [
        self::ENERGY => ['image' => 'officer-energy', 'icon' => 'fa-bolt'],
        self::CARGO => ['image' => 'officer-cargo', 'icon' => 'fa-rocket'],
        self::BUILD => ['image' => 'officer-build', 'icon' => 'fa-hammer'],
        self::YARD => ['image' => 'officer-yard', 'icon' => 'fa-industry'],
        self::GUARD => ['image' => 'officer-guard', 'icon' => 'fa-shield-alt'],
        self::RESEARCH => ['image' => 'officer-research', 'icon' => 'fa-flask'],
        self::MISSION => ['image' => 'officer-mission', 'icon' => 'fa-flag'],
        self::MARKET => ['image' => 'officer-market', 'icon' => 'fa-balance-scale'],
        self::SUPPLY => ['image' => 'officer-supply', 'icon' => 'fa-boxes'],
    ];

    /**
     * They share the resources on the planets, the others have settings.
     */
    const SHARING = [self::ENERGY, self::CARGO];

    /**
     * The order of the work after the shares.
     */
    const JOBS = [self::MISSION, self::SUPPLY, self::RESEARCH, self::BUILD, self::YARD, self::MARKET];

    /**
     * The seconds before an attack when a shield or the way to the mothership is needed.
     */
    const ALARM = 600;

    /**
     * The days => the Solarion.
     */
    const PRICES = [1 => 2, 3 => 6, 7 => 12, 14 => 20, 30 => 36];

    const DEFAULT_PERCENT = 50;

    /**
     * So many players in one run, the others follow a minute later.
     */
    const LIMIT = 100;

    public function __construct(
        protected Auth $auth,
        protected OfficerJobs $jobs,
        protected OfficerSettings $settings,
        protected ShieldManager $shieldManager,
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
            'shield_price' => (int) config('game.shield.solarion_count'),
            'market' => [
                'min' => (int) ceil(config('game.market.min_factor') * 100), 'max' => (int) floor(config('game.market.max_factor') * 100),
            ],
            'offers' => collect(static::PRICES)->map(fn ($price, $days) => [
                'days' => $days, 'price' => static::price($days),
            ])->values(),
            'officers' => collect(static::TYPES)->map(function ($values, $type) use ($user, $officers) {
                $officer = $officers->get($type);
                $isActive = (bool) $officer?->isActive();

                return [
                    'type' => $type,
                    'image' => NewsManager::image($values['image']),
                    'percent' => $officer?->percent ?? static::DEFAULT_PERCENT,
                    'total' => $officer?->total ?? 0,
                    'is_active' => $isActive,
                    'can_try' => $this->canTry($officer),
                    'expires_at' => $isActive ? $officer->expires_at->toDateTimeString() : null,
                    'settings' => $isActive ? (object) $officer->settings : null,
                    'options' => $isActive ? $this->settings->options($user, $officer) : [],
                ];
            })->values(),
            'planets' => $planets->map(fn (Planet $planet) => [
                'id' => $planet->id,
                'name' => $planet->display_name,
                'resource_id' => $planet->resource_id,
                'is_capital' => $planet->id == $user->capital_id,
                static::ENERGY => $this->jobs->hasBuilding($planet, Building::TYPE_PRODUCER),
                static::CARGO => $this->jobs->hasBuilding($planet, Building::TYPE_TRADER),
                'has_freighters' => $planet->id == $user->capital_id
                    || $planet->populations->whereIn('unit_id', $transporters)->sum('quantity') > 0
                    || $this->jobs->flying($planet, $user) > 0,
            ]),
        ];
    }

    /**
     * Hire an officer or let the officer stay longer.
     *
     * @param int         $price     the price which the player has seen, the first day is free
     * @param string|null $expiresAt the end which the player has seen, so two fast taps only pay once
     */
    public function hire(User $user, $type, $days, $price, $expiresAt = null)
    {
        $this->check($type);
        abort_unless(isset(static::PRICES[$days]), 404);
        abort_unless(static::price($days) === (int) $price || ($days === 1 && (int) $price === 0), 409);

        DB::transaction(function () use ($user, $type, $days, $price, $expiresAt) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $officers = $this->officers($user);
            $officer = $officers->get($type) ?: new Officer([
                'user_id' => $user->id, 'type' => $type, 'percent' => static::DEFAULT_PERCENT, 'total' => 0,
            ]);
            $isActive = $officer->isActive();

            abort_unless(($isActive ? $officer->expires_at->toDateTimeString() : null) === ($expiresAt ?: null), 409);

            abort_unless((int) $price > 0 || $this->canTry($officer), 409);

            if (! $user->hasSolarion($price)) {
                throw new HttpException(402);
            }

            if ((int) $price > 0) {
                $user->decrementSolarion($price);
            } else {
                $officer->is_tried = true;
            }

            $officer->fill([
                'expires_at' => ($isActive ? $officer->expires_at->copy() : Carbon::now())->addDays($days),
                'is_finished' => false,
            ]);

            if (! $isActive) {
                $officer->last_run_at = null;

                if (in_array($type, static::SHARING, true)) {
                    $this->share($user, $officer, $officer->percent ?: static::DEFAULT_PERCENT);
                }
            }

            $officer->save();
        }, 3);

        event(new UserUpdated($user->id));
    }

    /**
     * Change the share of the resources or the settings.
     */
    public function update(User $user, $type, $percent, ?array $settings = null)
    {
        $this->check($type);

        DB::transaction(function () use ($user, $type, $percent, $settings) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $officer = $this->officers($user)->get($type);

            abort_unless($officer?->isActive(), 404);

            if (! in_array($type, static::SHARING, true)) {
                abort_if($settings === null, 422);
                $officer->update(['settings' => $this->settings->clean($type, $settings)]);
            } elseif ($percent === null) {
                abort(422);
            } elseif ($officer->percent !== (int) $percent) {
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
        $this->guard();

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
        try {
            $this->as($userId, function (User $user) {
                $officers = $this->officers($user)->filter->isActive();

                if ($officers->isEmpty()) {
                    return;
                }

                // Nothing is produced on vacation, so the paid time waits, too.
                if (! $user->isOnVacation() && $user->is_enabled) {
                    if ($officers->hasAny(static::SHARING)) {
                        foreach ($user->planets()->with('grids.building')->orderBy('id')->get() as $planet) {
                            $this->workOn($planet->setRelation('user', $user), $user, $officers);
                        }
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
        }

        // Each job has its own transaction, so one problem does not undo the work of the others.
        foreach (Officer::where('user_id', $userId)->pluck('type')->intersect(static::JOBS)->isEmpty() ? [] : static::JOBS as $type) {
            rescue(fn () => $this->as($userId, function (User $user) use ($type) {
                $officer = $this->officers($user)->get($type);

                if (! $officer?->isActive() || $user->isOnVacation() || ! $user->is_enabled) {
                    return;
                }

                $count = (int) $this->jobs->{$type}($user, $officer->settings);

                if ($count > 0) {
                    $officer->increment('total', $count);
                    event(new UserUpdated($user->id));
                }
            }));
        }
    }

    /**
     * Protect the planets which are under attack. This can not wait for the next round.
     */
    protected function guard()
    {
        $officers = Officer::where('type', static::GUARD)->where('expires_at', '>', Carbon::now())->select('user_id');
        $userIds = Movement::whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])
            ->where('movements.ended_at', '>', Carbon::now())
            ->join('planets', 'planets.id', '=', 'movements.end_id')
            ->whereIn('planets.user_id', $officers)
            ->whereColumn('planets.user_id', '!=', 'movements.user_id')
            ->distinct()
            ->limit(static::LIMIT)
            ->pluck('planets.user_id');

        foreach ($userIds as $userId) {
            rescue(fn () => $this->as($userId, function (User $user) {
                $officer = $this->officers($user)->get(static::GUARD);

                if (! $officer?->isActive() || $user->isOnVacation() || ! $user->is_enabled) {
                    return;
                }

                $threats = Movement::whereIn('end_id', $user->planets()->select('id'))
                    ->whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])
                    ->where('user_id', '!=', $user->id)
                    ->where('ended_at', '>', Carbon::now())
                    ->orderBy('ended_at')
                    ->get()
                    ->groupBy('end_id');

                foreach ($user->planets()->with(['grids.building', 'shield'])->whereKey($threats->keys())->orderBy('id')->get() as $planet) {
                    $this->protect($planet->setRelation('user', $user), $user, $officer, $threats->get($planet->id));
                }
            }));
        }
    }

    /**
     * Raise a shield as late as possible, so it helps for a long time. If there
     * is none, at least the resources are not there any more.
     */
    protected function protect(Planet $planet, User $user, Officer $officer, Collection $threats)
    {
        $settings = $officer->settings;
        $end = $planet->shield?->ended_at;
        $open = $threats->filter(fn (Movement $movement) => ! $end || $end->lte($movement->ended_at));

        if ($open->isEmpty()) {
            return;
        }

        $isClose = $open->first()->ended_at->lte(Carbon::now()->addSeconds(static::ALARM));
        $day = "officer-shields:{$user->id}:".Carbon::now()->toDateString();

        if ($settings['shield'] && $isClose && (int) Cache::get($day, 0) < $settings['shields']
            && $user->hasSolarion(config('game.shield.solarion_count'))) {
            $this->shieldManager->createFromSolarion($planet);
            Cache::put($day, (int) Cache::get($day, 0) + 1, Carbon::now()->addDays(2));

            $officer->increment('total');
            $this->message($user, 'messages.officer.guarded.shield', ['planet' => $planet->display_name]);
            event(new UserUpdated($user->id));
            event(new PlanetUpdated($planet->id));

            return;
        }

        // The way from the capital takes no time, so its resources can work until the end.
        if (! $settings['rescue'] || ($planet->id == $user->capital_id && ! $isClose)) {
            return;
        }

        $sent = $this->jobs->rescue($planet, $user);

        // The mine goes on, but the player only wants to know it once.
        if ($sent > 0 && Cache::add("officer-rescue:{$planet->id}", 1, Carbon::now()->addHour())) {
            $officer->increment('total');
            $this->message($user, 'messages.officer.guarded.rescue', [
                'planet' => $planet->display_name, 'count' => $this->number($sent),
            ]);
        }

        if ($sent > 0) {
            event(new UserUpdated($user->id));
        }
    }

    /**
     * The managers of the game work with the current user, who is locked meanwhile.
     */
    protected function as($userId, callable $callback)
    {
        $guard = $this->auth->guard();
        $previous = $guard->hasUser() ? $guard->user() : null;

        try {
            DB::transaction(function () use ($guard, $userId, $callback) {
                if ($user = User::whereKey($userId)->lockForUpdate()->first()) {
                    $guard->setUser($user);
                    $callback($user);
                }
            });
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
        $energy = $this->jobs->hasBuilding($planet, Building::TYPE_PRODUCER) ? $officers->get(static::ENERGY) : null;
        $cargo = $this->jobs->hasBuilding($planet, Building::TYPE_TRADER) ? $officers->get(static::CARGO) : null;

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
        $due = $stocks->toBase()->filter(fn (Stock $stock) => $stock->officer_due > 0);
        $quantities = $this->jobs->ship($planet, $user, $due->pluck('officer_due', 'resource_id'));

        $this->load($due->filter(fn (Stock $stock) => $quantities->has($stock->resource_id)), $quantities);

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

            $this->message($officer->user, "messages.officer.finished.{$officer->type}", ['total' => $this->number($officer->total)]);
        }
    }

    protected function message(User $user, $key, array $values)
    {
        $message = Message::create([
            'recipient_id' => $user->id,
            'message' => trans($key, $values, $user->preferredLocale()),
        ]);

        rescue(fn () => $user->notify(new MessageSended($message->id, false)));
    }

    protected function number($value)
    {
        return number_format($value, 0, ',', '.');
    }

    /**
     * Two officers can never take more than everything. The new share is also
     * for what is already on the planets.
     */
    protected function share(User $user, Officer $officer, int $percent)
    {
        $officer->percent = $percent;

        $this->officers($user)
            ->filter(fn (Officer $other) => in_array($other->type, static::SHARING, true) && $other->type !== $officer->type && $other->isActive() && $other->percent > 100 - $percent)
            ->each->update(['percent' => 100 - $percent]);

        Stock::whereIn('planet_id', $user->planets()->select('id'))->update(['officer_kept' => 0, 'officer_due' => 0]);
    }

    /**
     * The first day of every officer is free.
     */
    protected function canTry(?Officer $officer)
    {
        return config('game.officer.has_trial') && ! $officer?->is_tried && ! $officer?->isActive();
    }

    protected function officers(User $user)
    {
        return Officer::where('user_id', $user->id)->get()
            ->each(fn (Officer $officer) => $officer->settings = $this->settings->clean($officer->type, $officer->settings))
            ->keyBy('type')
            ->toBase();
    }

    protected function check($type)
    {
        abort_unless(static::isEnabled() && isset(static::TYPES[$type]), 404);
    }
}
