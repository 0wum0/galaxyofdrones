<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Sector;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wormhole;
use App\Models\Wreck;
use App\Notifications\MessageSended;
use App\Starmap\Generator;
use App\Support\Bounds;
use App\Support\Language;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiscoveryManager
{
    /**
     * The players of the last days get something to discover.
     */
    const ACTIVE_DAYS = 30;

    /**
     * The effects of the planet types by the resource.
     */
    const WORLDS = [
        1 => ['supply'],
        2 => ['capacity'],
        3 => ['production_rate'],
        4 => ['mining_rate'],
        5 => ['construction_time_bonus'],
        6 => ['defense_bonus'],
        7 => ['mining_rate', 'production_rate'],
    ];

    /**
     * The effects of the sectors.
     */
    const SECTORS = [
        Sector::ASTEROIDS => 'mining_rate',
        Sector::PULSAR => 'production_rate',
    ];

    /**
     * A new player finds the sectors in this distance.
     */
    const NEAR = 3500;

    /**
     * A passage has to be worth it.
     */
    const MIN_PASSAGE = 5000;

    /**
     * The ships which can salvage a wreck.
     */
    const SALVAGE_TYPES = [Unit::TYPE_MINER, Unit::TYPE_TRANSPORTER, Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER];

    /**
     * The contents of a blackbox with their chances.
     */
    const BLACKBOX = ['solarion' => 25, 'prototype' => 25, 'map' => 25, 'data' => 25];

    protected $sectors;

    public function __construct(protected StorageManager $storageManager)
    {
    }

    /**
     * Is there something to discover?
     *
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.discovery.is_enabled');
    }

    /**
     * Forget the sectors.
     */
    public function forget()
    {
        $this->sectors = null;
    }

    /**
     * Get all sectors.
     *
     * @return Collection
     */
    public function sectors()
    {
        return $this->isEnabled() ? $this->sectors ??= Sector::orderBy('id')->get() : collect();
    }

    /**
     * Get the sector of a position.
     *
     * @return Sector|null
     */
    public function sectorAt($x, $y)
    {
        return $this->sectors()->first(fn (Sector $sector) => $sector->contains($x, $y));
    }

    /**
     * Add the effects of the planet type and the sector.
     *
     * @return array
     */
    public function apply(Planet $planet, array $attributes)
    {
        if (! $this->isEnabled()) {
            return $attributes;
        }

        $bonuses = array_fill_keys(static::WORLDS[$planet->resource_id] ?? [], config('game.discovery.world_bonus') / 100);
        $sector = static::SECTORS[$this->sectorAt($planet->x, $planet->y)?->type] ?? null;

        if ($sector) {
            $bonuses[$sector] = ($bonuses[$sector] ?? 0) + config('game.discovery.sector_bonus') / 100;
        }

        foreach ($bonuses as $name => $bonus) {
            if (! array_key_exists($name, $attributes) || $bonus <= 0) {
                continue;
            }

            if ($name === 'defense_bonus') {
                $attributes[$name] += $bonus;
            } elseif ($name === 'construction_time_bonus') {
                $attributes[$name] = 1 - max(0, 1 - $attributes[$name]) * (1 - min(1, $bonus));
            } elseif ($attributes[$name]) {
                $attributes[$name] = (int) round($attributes[$name] * (1 + $bonus));
            }
        }

        return $attributes;
    }

    /**
     * Get the bonus for the defense in a battle. The shields are weak in a nebula.
     *
     * @return float
     */
    public function defenseBonus(Planet $planet)
    {
        $bonus = (1 + (float) $planet->defense_bonus) * (1 + app(CouncilManager::class)->bonus(CouncilManager::DEFENSE)) - 1;

        return $this->sectorAt($planet->x, $planet->y)?->type === Sector::NEBULA
            ? (1 + $bonus) * (1 - config('game.discovery.nebula_penalty') / 100) - 1
            : $bonus;
    }

    /**
     * Is the fleet hidden in a nebula?
     *
     * @return bool
     */
    public function isHidden(Movement $movement)
    {
        [$x, $y] = $movement->position();

        return $this->sectorAt($x, $y)?->type === Sector::NEBULA;
    }

    /**
     * Get the open wormholes.
     *
     * @return Collection
     */
    public function wormholes()
    {
        return $this->isEnabled()
            ? Wormhole::where('ended_at', '>', Carbon::now())->orderBy('id')->get()
            : collect();
    }

    /**
     * Get the shortest way between two positions. It can lead through a wormhole.
     *
     * @return array the distance and the passage [entry x, entry y, exit x, exit y]
     */
    public function route($startX, $startY, $endX, $endY)
    {
        $distance = hypot($endX - $startX, $endY - $startY);
        $passage = null;

        foreach ($this->wormholes() as $wormhole) {
            $ends = [$wormhole->x, $wormhole->y, $wormhole->end_x, $wormhole->end_y];

            foreach ([$ends, [$ends[2], $ends[3], $ends[0], $ends[1]]] as $way) {
                $length = hypot($way[0] - $startX, $way[1] - $startY) + hypot($endX - $way[2], $endY - $way[3]);

                if ($length < $distance) {
                    $distance = $length;
                    $passage = $way;
                }
            }
        }

        return [$distance, $passage];
    }

    /**
     * Get the wrecks the player knows.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function wrecks(User $user)
    {
        return Wreck::visibleTo($user)->when(! $this->isEnabled(), fn ($query) => $query->whereRaw('1 = 0'));
    }

    /**
     * Get the discoveries on the map.
     *
     * @return array
     */
    public function features(User $user, Bounds $bounds)
    {
        $feature = fn ($type, $item, $x, $y, array $properties = []) => [
            'type' => 'Feature',
            'properties' => ['type' => 'discovery', 'kind' => $type, 'id' => $item->id] + $properties,
            'geometry' => ['type' => 'Point', 'coordinates' => [$x, $y]],
        ];

        $isInside = fn ($x, $y, $radius = 0) => $x + $radius >= $bounds->minX() && $x - $radius <= $bounds->maxX()
            && $y + $radius >= $bounds->minY() && $y - $radius <= $bounds->maxY();

        $features = $this->sectors()
            ->filter(fn (Sector $sector) => $isInside($sector->x, $sector->y, $sector->radius))
            ->map(fn (Sector $sector) => $feature('sector', $sector, $sector->x, $sector->y, [
                'name' => $sector->name,
                'image' => $sector->type,
                'radius' => $sector->radius,
            ]))
            ->values();

        $council = app(CouncilManager::class);

        if ($council->isLaw(CouncilManager::TRUCE)) {
            $features->push([
                'type' => 'Feature',
                'properties' => [
                    'type' => 'discovery', 'kind' => 'core', 'id' => 0, 'image' => 'core',
                    'name' => trans('messages.discovery.core'), 'radius' => $council->coreRadius(),
                ],
                'geometry' => ['type' => 'Point', 'coordinates' => [$council->center(), $council->center()]],
            ]);
        }

        $structures = app(SiegeManager::class)->structures()
            ->whereBetween('x', [$bounds->minX(), $bounds->maxX()])
            ->whereBetween('y', [$bounds->minY(), $bounds->maxY()])
            ->limit(100)
            ->get();

        foreach ($structures as $structure) {
            $features->push($feature('works', $structure, $structure->x, $structure->y, [
                'name' => "{$structure->name} [{$structure->alliance->tag}]",
                'image' => "works-{$structure->type}",
                'status' => $structure->alliance_id == $user->alliance_id ? 'ally' : 'foreign',
            ]));
        }

        $moonManager = app(MoonManager::class);

        $moons = $moonManager->moons()
            ->whereBetween('x', [$bounds->minX(), $bounds->maxX()])
            ->whereBetween('y', [$bounds->minY(), $bounds->maxY()])
            ->limit(150)
            ->get();

        foreach ($moons as $moon) {
            $features->push($feature('moon', $moon, $moon->x, $moon->y, [
                'name' => $moon->name,
                'image' => "moon-{$moon->type}",
                'status' => match (true) {
                    ! $moon->user_id => 'free',
                    $moon->user_id == $user->id => 'own',
                    $user->isCompanionOf($moon->user) => 'ally',
                    default => 'foreign',
                },
            ]));
        }

        foreach ($this->wormholes() as $wormhole) {
            foreach ([[$wormhole->x, $wormhole->y], [$wormhole->end_x, $wormhole->end_y]] as [$x, $y]) {
                if ($isInside($x, $y)) {
                    $features->push($feature('wormhole', $wormhole, $x, $y, [
                        'name' => trans('messages.discovery.wormhole'),
                        'image' => 'wormhole',
                    ]));
                }
            }
        }

        $wrecks = $this->wrecks($user)
            ->whereBetween('x', [$bounds->minX(), $bounds->maxX()])
            ->whereBetween('y', [$bounds->minY(), $bounds->maxY()])
            ->limit(100)
            ->get();

        foreach ($wrecks as $wreck) {
            $features->push($feature('wreck', $wreck, $wreck->x, $wreck->y, [
                'name' => trans('messages.discovery.'.($wreck->is_asteroid ? 'asteroid' : ($wreck->user_id ? 'secret' : 'wreck'))),
                'image' => $wreck->is_asteroid ? 'asteroid' : 'wreck',
                'is_secret' => (bool) $wreck->user_id,
            ]));
        }

        return $features->all();
    }

    /**
     * Update the world. It is called by the cronjob.
     *
     * @return int
     */
    public function run()
    {
        Wormhole::where('ended_at', '<=', Carbon::now())->delete();
        Wreck::where('ended_at', '<=', Carbon::now())->delete();
        $this->forget();
        app(SiegeManager::class)->run();
        app(MoonManager::class)->run();

        $count = 0;

        if ($this->isEnabled()) {
            $players = $this->players()->with('capital')->get()->filter->capital->values();

            foreach ($players as $player) {
                $count += $this->spawnSectors($player);
                $count += $this->spawnDrift($player) ? 1 : 0;
            }

            $count += $this->spawnWormhole($players) ? 1 : 0;

            // A new asteroid drifts by every few hours.
            foreach ($this->sectors()->where('type', Sector::ASTEROIDS) as $sector) {
                if ($players->isNotEmpty() && mt_rand(1, 120) === 1) {
                    $count += $this->spawnAsteroid($sector, $players) ? 1 : 0;
                }
            }
        }

        $this->sync();

        return $count;
    }

    /**
     * Update the planets if the settings or the sectors have changed.
     */
    protected function sync()
    {
        $sectors = $this->sectors();

        $state = md5(json_encode([
            $this->isEnabled(),
            config('game.discovery.world_bonus'),
            config('game.discovery.sector_bonus'),
            $sectors->map(fn (Sector $sector) => $sector->only(['type', 'x', 'y', 'radius'])),
        ]));

        if (Cache::get('discovery-state') !== $state) {
            app(StateManager::class)->syncAll();
            Cache::forever('discovery-state', $state);
        }
    }

    protected function players()
    {
        return User::where('is_bot', false)
            ->where('is_enabled', true)
            ->whereNotNull('started_at')
            ->where('last_login', '>=', Carbon::now()->subDays(static::ACTIVE_DAYS));
    }

    /**
     * Every player finds all types of the sectors near the own capital.
     *
     * @return int
     */
    protected function spawnSectors(User $user)
    {
        $capital = $user->capital;

        $known = $this->sectors()
            ->filter(fn (Sector $sector) => hypot($sector->x - $capital->x, $sector->y - $capital->y) <= static::NEAR)
            ->pluck('type');

        $count = 0;

        foreach (array_diff(Sector::TYPES, $known->all()) as $type) {
            for ($i = 0; $i < 20; $i++) {
                $radius = mt_rand(500, 1000);
                [$x, $y] = $this->randPosition($capital, $radius + 300, static::NEAR - 200);

                if ($this->isFree($x, $y, $radius)) {
                    Sector::create(['type' => $type, 'x' => $x, 'y' => $y, 'radius' => $radius]);
                    $this->forget();
                    $count++;

                    break;
                }
            }
        }

        return $count;
    }

    /**
     * The sectors do not overlap and do not surprise the capitals.
     */
    protected function isFree($x, $y, $radius)
    {
        if ($this->sectors()->contains(fn (Sector $sector) => hypot($sector->x - $x, $sector->y - $y) < $sector->radius + $radius)) {
            return false;
        }

        return ! Planet::inBounds(new Bounds($x - $radius, $y - $radius, $x + $radius, $y + $radius))
            ->whereIn('id', User::whereNotNull('capital_id')->select('capital_id'))
            ->exists();
    }

    /**
     * Let a wreck drift by.
     *
     * @return Wreck|null
     */
    protected function spawnDrift(User $user)
    {
        $last = $user->wreck_spawned_at;

        if ($last && $last->copy()->addSeconds(config('game.discovery.wreck_interval')) > Carbon::now()) {
            return null;
        }

        User::whereKey($user->id)->toBase()->update(['wreck_spawned_at' => Carbon::now()]);

        [$x, $y] = $this->randPosition($user->capital, 300, 1500);

        return $this->createWreck($x, $y, $this->amount($user), mt_rand(0, 1) === 1);
    }

    /**
     * Let a rich asteroid drift into the sector. Only mining drones can use it.
     *
     * @return Wreck|null
     */
    public function spawnAsteroid(Sector $sector, Collection $players)
    {
        $range = [$sector->radius * -0.6, $sector->radius * 0.6];

        $asteroids = Wreck::where('is_asteroid', true)
            ->whereBetween('x', [$sector->x - $sector->radius, $sector->x + $sector->radius])
            ->whereBetween('y', [$sector->y - $sector->radius, $sector->y + $sector->radius])
            ->count();

        if ($asteroids >= config('game.discovery.asteroid_count')) {
            return null;
        }

        $player = $players->sortBy(fn (User $user) => hypot($user->capital->x - $sector->x, $user->capital->y - $sector->y))->first();

        return $this->createWreck(
            $sector->x + mt_rand(...$range), $sector->y + mt_rand(...$range), 4 * $this->amount($player), false, null, true
        );
    }

    /**
     * Prepare the ships for the target. An asteroid needs the drill, it also makes room for more ore.
     *
     * @return Collection
     */
    protected function equip(User $user, $units, Wreck $wreck)
    {
        $technologyManager = app(TechnologyManager::class);
        $technologyManager->tune($user, $units);
        $factor = $technologyManager->factor($user, TechnologyManager::SALVAGE);

        if (! $wreck->is_asteroid) {
            return collect($units)->each(fn (Unit $unit) => $unit->load_factor = $factor);
        }

        $drill = fn (Unit $unit) => app(DesignManager::class)->special($user, $unit->id, 'drill');

        return collect($units)->filter(fn (Unit $unit) => $drill($unit) > 0)->values()
            ->each(fn (Unit $unit) => $unit->load_factor = $factor * (1 + $drill($unit) / 100));
    }

    /**
     * Get the room for the goods.
     *
     * @return int
     */
    protected function room(Unit $unit)
    {
        return (int) round($unit->capacity * ($unit->load_factor ?? 1));
    }

    /**
     * The usual amount grows with the empire.
     */
    protected function amount(User $user)
    {
        return max(300, (int) round($user->planets()->sum('capacity') * 0.25));
    }

    protected function createWreck($x, $y, $amount, $hasBlackbox, ?User $user = null, $isAsteroid = false)
    {
        $resources = Resource::where('is_unlocked', true)->pluck('id')->shuffle()->take(mt_rand(1, 3));
        $quantity = (int) floor($amount / max(1, $resources->count()));

        if ($quantity < 1 && ! $hasBlackbox) {
            return null;
        }

        return Wreck::create([
            'user_id' => $user?->id,
            'x' => $this->clamp($x),
            'y' => $this->clamp($y),
            'resources' => $resources->mapWithKeys(fn ($id) => [$id => $quantity])->filter()->all(),
            'has_blackbox' => $hasBlackbox,
            'is_asteroid' => $isAsteroid,
            'ended_at' => Carbon::now()->addSeconds(config('game.discovery.wreck_lifetime')),
        ]);
    }

    /**
     * Open a wormhole between two players who are far away from each other.
     *
     * @return Wormhole|null
     */
    protected function spawnWormhole(Collection $players)
    {
        $last = Cache::get('wormhole-opened');

        if ($players->isEmpty()
            || Wormhole::count() >= config('game.discovery.wormhole_count')
            || ($last && $last + config('game.discovery.wormhole_interval') > Carbon::now()->timestamp)) {
            return null;
        }

        $capital = $players->random()->capital;
        [$x, $y] = $this->randPosition($capital, 400, 1500);

        $other = Planet::whereIn('id', User::whereNotNull('started_at')->whereNotNull('capital_id')->select('capital_id'))
            ->get(['id', 'x', 'y'])
            ->filter(fn (Planet $planet) => hypot($planet->x - $x, $planet->y - $y) >= static::MIN_PASSAGE + 1500)
            ->whenEmpty(fn () => Planet::whereNull('user_id')->inRandomOrder()->limit(50)->get(['id', 'x', 'y'])
                ->filter(fn (Planet $planet) => hypot($planet->x - $x, $planet->y - $y) >= static::MIN_PASSAGE + 1500))
            ->shuffle()
            ->first();

        if (! $other) {
            return null;
        }

        [$endX, $endY] = $this->randPosition($other, 400, 1500);

        Cache::forever('wormhole-opened', Carbon::now()->timestamp);

        $wormhole = Wormhole::create([
            'x' => $x, 'y' => $y, 'end_x' => $endX, 'end_y' => $endY,
            'ended_at' => Carbon::now()->addSeconds(mt_rand(24 * 3600, 48 * 3600)),
        ]);

        app(NewsManager::class)->wormhole($wormhole);

        return $wormhole;
    }

    protected function randPosition(Planet $planet, $min, $max)
    {
        $angle = mt_rand(0, 6283) / 1000;
        $distance = mt_rand($min, max($min, $max));

        return [
            $this->clamp($planet->x + cos($angle) * $distance),
            $this->clamp($planet->y + sin($angle) * $distance),
        ];
    }

    protected function clamp($value)
    {
        return (int) min(Generator::SIZE - 1, max(0, round($value)));
    }

    /**
     * A big battle leaves a wreck.
     *
     * @return Wreck|null
     */
    public function battle(BattleLog $battleLog, $x, $y)
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $value = $battleLog->attackerUnits()->get()->concat($battleLog->defenderUnits()->get())
            ->sum(fn (Unit $unit) => $unit->pivot->losses * $unit->getRawOriginal('train_cost'));

        $wreck = $this->debris($value, $x, $y);

        if ($wreck) {
            app(MoonManager::class)->form($battleLog, $value);
        }

        return $wreck;
    }

    /**
     * Create the wreck of the lost value.
     *
     * @return Wreck|null
     */
    public function debris($value, $x, $y)
    {
        $min = max(1, config('game.discovery.wreck_min_value'));

        if ($value < $min) {
            return null;
        }

        return $this->createWreck(
            $x + mt_rand(-60, 60),
            $y + 110 + mt_rand(0, 40),
            $value * config('game.discovery.wreck_share') / 100 * (1 + app(CouncilManager::class)->bonus(CouncilManager::SALVAGE)),
            $value >= 4 * $min || mt_rand(1, 4) === 1
        );
    }

    /**
     * Get the ships and the flight times of the planets of the player.
     *
     * @return Collection
     */
    public function hangars(User $user, Wreck $wreck)
    {
        $user->loadMissing('units');

        return $user->planets()->with('populations.unit')->get()->map(function (Planet $planet) use ($user, $wreck) {
            $units = $this->equip($user, $this->storageManager->hangar($planet, $user, static::SALVAGE_TYPES), $wreck);

            return [
                'id' => $planet->id,
                'name' => $planet->display_name,
                'resource_id' => $planet->resource_id,
                'units' => $units->map(fn (Unit $unit) => [
                    'id' => $unit->id,
                    'name' => $unit->translation('name'),
                    'quantity' => (int) $unit->available,
                    'capacity' => $this->room($unit),
                    'seconds' => $this->seconds($planet, $wreck, $unit->speed),
                ])->values(),
            ];
        })
            ->filter(fn ($planet) => $planet['units']->isNotEmpty())
            ->sortBy(fn ($planet) => $planet['units']->min('seconds'))
            ->values();
    }

    protected function seconds(Planet $planet, Wreck $wreck, $speed)
    {
        $distance = hypot($planet->x - $wreck->x, $planet->y - $wreck->y);

        return max(1, (int) round($distance / Planet::AU_PER_PIXEL * config('game.movement.time_offset') / max(0.01, $speed)));
    }

    /**
     * Send ships to a wreck.
     *
     * @return Movement
     */
    public function send(User $user, $wreckId, $planetId, Collection $quantities)
    {
        return DB::transaction(function () use ($user, $wreckId, $planetId, $quantities) {
            $wreck = $this->wrecks($user)->whereKey($wreckId)->first() ?: $this->fail('gone');
            $planet = $user->planets()->whereKey($planetId)->first() ?: $this->fail('no_ships');
            $planet->setRelation('user', $user);

            $units = Unit::findAllByIds($quantities->keys());

            if ($units->isEmpty() || $units->count() != $quantities->count()) {
                $this->fail('no_ships');
            }

            foreach ($units as $unit) {
                if (! in_array($unit->type, static::SALVAGE_TYPES)
                    || ! $this->storageManager->hasPopulation($planet, $unit, $quantities->get($unit->id))) {
                    $this->fail('no_ships');
                }
            }

            if ($this->equip($user, $units, $wreck)->count() !== $units->count()) {
                $this->fail('no_drill');
            }

            $endedAt = Carbon::now()->addSeconds($this->seconds($planet, $wreck, $units->min('speed')));

            if ($endedAt >= $wreck->ended_at) {
                $this->fail('too_late');
            }

            $movement = Movement::create([
                'start_id' => $planet->id,
                'end_id' => $planet->id,
                'user_id' => $user->id,
                'type' => Movement::TYPE_SALVAGE,
                'wreck_id' => $wreck->id,
                'end_x' => $wreck->x,
                'end_y' => $wreck->y,
                'ended_at' => $endedAt,
            ]);

            foreach ($units as $unit) {
                $this->storageManager->decrementPopulation($planet, $unit, $quantities->get($unit->id));
                $movement->units()->attach($unit->id, ['quantity' => $quantities->get($unit->id)]);
            }

            app(MovementManager::class)->launch($movement);

            return $movement;
        });
    }

    /**
     * The fleet has reached the wreck.
     */
    public function salvage(Movement $movement)
    {
        $user = $movement->user;
        $wreck = Wreck::whereKey($movement->wreck_id)->lockForUpdate()->first();

        if (! $wreck) {
            $this->message($user, trans('messages.discovery.message_empty'));
            app(FleetManager::class)->sendHome($movement);

            return;
        }

        $capacity = (int) $this->equip($user, $movement->units, $wreck)->sum(fn (Unit $unit) => $this->room($unit) * $unit->pivot->quantity);
        $resources = $wreck->resources;
        $cargo = [];

        foreach (Resource::whereKey(array_keys($resources))->orderByDesc('sort_order')->get() as $resource) {
            $quantity = min($capacity, (int) $resources[$resource->id]);

            if ($quantity > 0) {
                $cargo[$resource->id] = $quantity;
                $capacity -= $quantity;
                $resources[$resource->id] -= $quantity;
            }
        }

        $resources = array_filter($resources);

        $text = $cargo
            ? trans('messages.discovery.message_salvaged', ['cargo' => $this->names($cargo)])
            : trans('messages.discovery.message_nothing');

        if ($wreck->has_blackbox) {
            $text .= "\n\n".$this->openBlackbox($user, $movement, $wreck);
        }

        if ($resources) {
            $wreck->update(['resources' => $resources, 'has_blackbox' => false]);
            $text .= "\n\n".trans('messages.discovery.message_rest', ['cargo' => $this->names($resources)]);
        } else {
            $wreck->delete();
        }

        $this->message($user, $text);
        app(FleetManager::class)->sendHome($movement, $cargo);
        event(new UserUpdated($user->id));
    }

    protected function names(array $resources)
    {
        $items = Resource::whereKey(array_keys($resources))->orderBy('sort_order')->get();

        return $items->map(fn (Resource $resource) => $this->number($resources[$resource->id]).' '.$resource->translation('name'))->implode(', ');
    }

    protected function number($value)
    {
        return Language::number($value);
    }

    /**
     * Decrypt the blackbox.
     *
     * @return string the message for the player
     */
    protected function openBlackbox(User $user, Movement $movement, Wreck $wreck)
    {
        $type = $this->randContent();

        if ($type === 'prototype') {
            $unit = Unit::whereIn('type', [Unit::TYPE_FIGHTER])->inRandomOrder()->first();

            if ($unit) {
                $quantity = max(1, (int) round((1 + $user->level / 2) * 5 / $unit->supply));
                $own = $movement->units->firstWhere('id', $unit->id);

                $own
                    ? $movement->units()->updateExistingPivot($unit->id, ['quantity' => $own->pivot->quantity + $quantity])
                    : $movement->units()->attach($unit->id, ['quantity' => $quantity]);

                $movement->load('units');

                return trans('messages.discovery.box_prototype', ['ships' => $this->number($quantity).' '.$unit->translation('name')]);
            }
        }

        if ($type === 'map' && $user->capital) {
            [$x, $y] = $this->randPosition($user->capital, 1000, 3000);
            $this->createWreck($x, $y, 3 * $this->amount($user), false, $user);

            return trans('messages.discovery.box_map', ['x' => $this->clamp($x), 'y' => $this->clamp($y)]);
        }

        if ($type === 'solarion') {
            $solarion = mt_rand(1, 3);
            $user->incrementSolarionAndExperience($solarion, 0);

            return trans('messages.discovery.box_solarion', ['count' => $solarion]);
        }

        $experience = 100 * max(1, $user->level);
        $user->incrementSolarionAndExperience(0, $experience);

        return trans('messages.discovery.box_data', ['experience' => $this->number($experience)]);
    }

    protected function randContent()
    {
        $value = mt_rand(1, array_sum(static::BLACKBOX));

        foreach (static::BLACKBOX as $type => $chance) {
            if (($value -= $chance) <= 0) {
                return $type;
            }
        }
    }

    protected function message(User $user, $text)
    {
        if ($user->is_bot) {
            return;
        }

        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);
        $user->notify(new MessageSended($message->id, false));
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['discovery' => trans("messages.discovery.{$message}")]);
    }
}
