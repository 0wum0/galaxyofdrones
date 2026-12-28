<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Models\Movement;
use App\Models\Unit;
use App\Models\UnitDesign;
use App\Models\User;
use App\Models\UserBlueprint;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The players choose the modules of their drones. Every module has an
 * advantage and a disadvantage.
 */
class DesignManager
{
    const LASER = 'laser';
    const ARMOR = 'armor';
    const ENGINE = 'engine';
    const CARGO = 'cargo';
    const SENSOR = 'sensor';
    const LIGHT = 'light';
    const STEALTH = 'stealth';
    const BREAKER = 'breaker';
    const DRILL = 'drill';
    const CLAW = 'claw';
    const SHELL = 'shell';
    const CORE = 'core';

    /**
     * The icon and the percentages of each module.
     */
    const MODULES = [
        self::LASER => ['fa-crosshairs', ['attack' => 8, 'speed' => -4]],
        self::ARMOR => ['fa-shield-alt', ['defense' => 8, 'speed' => -4]],
        self::ENGINE => ['fa-rocket', ['speed' => 8, 'time' => 6]],
        self::CARGO => ['fa-boxes', ['capacity' => 15, 'speed' => -4]],
        self::SENSOR => ['fa-satellite-dish', ['detection' => 15, 'time' => 6]],
        self::LIGHT => ['fa-feather', ['time' => -10, 'speed' => -4]],
        self::STEALTH => ['fa-user-secret', ['stealth' => 20, 'capacity' => -10]],
        self::BREAKER => ['fa-bomb', ['breaker' => 20, 'defense' => -4]],
        self::DRILL => ['fa-gem', ['drill' => 25, 'speed' => -4]],
        self::CLAW => ['fa-spider', ['attack' => 14]],
        self::SHELL => ['fa-bug', ['defense' => 14]],
        self::CORE => ['fa-atom', ['speed' => 12]],
    ];

    /**
     * Only the swarm has the blueprints of these modules.
     */
    const SWARM = [self::CLAW, self::SHELL, self::CORE];

    /**
     * These values do not change the drone itself.
     */
    const SPECIALS = ['stealth', 'breaker', 'drill'];

    /**
     * The modules by player and unit. They are needed often, so they are loaded once.
     *
     * @var array
     */
    protected $designs = [];

    /**
     * The abilities by unit.
     *
     * @var array|null
     */
    protected $abilities;

    /**
     * Load the designs again.
     */
    public function forget()
    {
        $this->designs = [];
        $this->abilities = null;
    }

    /**
     * The needed level of the player for each slot.
     */
    const LEVELS = [2, 5, 9];

    /**
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.design.is_enabled');
    }

    /**
     * Get the names of the modules.
     *
     * @return array
     */
    public static function names()
    {
        $types = array_keys(static::MODULES);

        return array_combine($types, array_map(fn ($type) => trans("messages.design.modules.{$type}.name"), $types));
    }

    /**
     * Which modules make sense for the unit?
     *
     * @return array
     */
    public static function modulesFor(Unit $unit)
    {
        $isFighter = in_array($unit->type, [Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER]);

        return array_values(array_filter(array_keys(static::MODULES), fn ($type) => match ($type) {
            static::LASER, static::ARMOR, static::BREAKER, static::CLAW, static::SHELL => $isFighter,
            static::DRILL => in_array($unit->type, [Unit::TYPE_TRANSPORTER, Unit::TYPE_MINER]),
            static::CARGO => $unit->capacity > 0,
            static::SENSOR => $unit->detection > 0,
            default => true,
        }));
    }

    /**
     * Get the factors of the designs, for example 1.16 for the attack.
     *
     * @return array the factors by unit
     */
    public function factors(?User $user)
    {
        if (! $user || ! $this->isEnabled()) {
            return [];
        }

        $slots = $this->slots($user);

        if (! $slots) {
            return [];
        }

        return UnitDesign::where('user_id', $user->id)->get()->mapWithKeys(function (UnitDesign $design) use ($slots) {
            $values = [];

            foreach (array_filter(array_slice($design->modules(), 0, $slots)) as $module) {
                foreach (static::MODULES[$module][1] ?? [] as $name => $value) {
                    if (! in_array($name, static::SPECIALS)) {
                        $values[$name] = ($values[$name] ?? 0) + $value;
                    }
                }
            }

            return [$design->unit_id => array_map(fn ($value) => 1 + $value / 100, $values)];
        })->all();
    }

    /**
     * Get the special value of the unit in percent, for example 40 for two modules.
     *
     * @return int
     */
    public function special(?User $user, $unitId, $name)
    {
        $innate = $this->innate($unitId, $name);

        if (! $user || ! $this->isEnabled()) {
            return $innate;
        }

        $designs = $this->designs[$user->id] ??= UnitDesign::where('user_id', $user->id)->get()
            ->mapWithKeys(fn (UnitDesign $design) => [$design->unit_id => array_filter(array_slice($design->modules(), 0, $this->slots($user)))])
            ->all();

        return $innate + array_sum(array_map(fn ($module) => static::MODULES[$module][1][$name] ?? 0, $designs[$unitId] ?? []));
    }

    /**
     * Get the special value which the drone has without a module.
     *
     * @return int
     */
    protected function innate($unitId, $name)
    {
        $this->abilities ??= Unit::whereNotNull('ability')->pluck('ability', 'id')->all();

        return Unit::ABILITIES[$this->abilities[$unitId] ?? null][$name] ?? 0;
    }

    /**
     * Get the average of the special value, weighted by the quantities.
     *
     * @return float for example 0.2
     */
    public function average(?User $user, iterable $units, $name, $attribute = null)
    {
        $total = 0;
        $sum = 0;

        foreach ($units as $unit) {
            $weight = $unit->pivot->quantity * ($attribute ? $unit->{$attribute} : 1);
            $total += $weight;
            $sum += $weight * $this->special($user, $unit->id, $name);
        }

        return $total ? $sum / $total / 100 : 0;
    }

    /**
     * Is the whole fleet invisible for strangers?
     *
     * @return bool
     */
    public function isStealthy(Movement $movement)
    {
        return $movement->units->isNotEmpty()
            && $movement->units->every(fn (Unit $unit) => $this->special($movement->user, $unit->id, 'stealth') > 0);
    }

    /**
     * Get the blueprints of the player.
     *
     * @return array
     */
    public function blueprints(User $user)
    {
        return UserBlueprint::where('user_id', $user->id)->orderBy('id')->pluck('type')->all();
    }

    /**
     * Give the player a new blueprint of the swarm.
     *
     * @return string|null the name, null if the player already has all
     */
    public function giveBlueprint(User $user)
    {
        $missing = array_diff(static::SWARM, $this->blueprints($user));

        if (! $missing) {
            return null;
        }

        $type = $missing[array_rand($missing)];
        UserBlueprint::create(['user_id' => $user->id, 'type' => $type]);

        return trans("messages.design.modules.{$type}.name");
    }

    /**
     * How many slots may the player use?
     *
     * @return int
     */
    public function slots(User $user)
    {
        return count(array_filter(static::LEVELS, fn ($level) => $user->level >= $level));
    }

    /**
     * Get everything for the workshop.
     *
     * @return array
     */
    public function state(User $user)
    {
        $designs = UnitDesign::where('user_id', $user->id)->get()->keyBy('unit_id');
        $slots = $this->slots($user);
        $blueprints = $this->blueprints($user);
        $units = $user->units()->wherePivot('is_researched', true)->orderBy('sort_order')->get();
        app(TechnologyManager::class)->tune($user, $units, false);

        return [
            'is_enabled' => $this->isEnabled(),
            'cost' => (int) config('game.design.cost'),
            'slots' => array_map(fn ($index) => [
                'level' => static::LEVELS[$index],
                'is_open' => $index < $slots,
            ], array_keys(static::LEVELS)),
            'modules' => collect(static::MODULES)->map(fn ($module, $type) => [
                'type' => $type,
                'icon' => $module[0],
                'image' => NewsManager::image("module-{$type}"),
                'name' => trans("messages.design.modules.{$type}.name"),
                'description' => trans("messages.design.modules.{$type}.description"),
                'values' => $module[1],
                'is_locked' => in_array($type, static::SWARM) && ! in_array($type, $blueprints),
            ])->values(),
            'units' => $units->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'name' => $unit->translation('name'),
                'modules' => $designs->get($unit->id)?->modules() ?? array_fill(0, count(static::LEVELS), null),
                'available' => static::modulesFor($unit),
                'remaining' => $this->remaining($designs->get($unit->id)),
                'stats' => array_filter([
                    'attack' => $unit->attack,
                    'defense' => $unit->defense,
                    'speed' => $unit->speed,
                    'capacity' => $unit->capacity,
                    'detection' => $unit->detection,
                    'time' => $unit->train_time,
                ]),
            ]),
        ];
    }

    /**
     * Get the energy for the new modules. Later slots are more expensive.
     *
     * @return int
     */
    public function cost(array $before, array $after)
    {
        $cost = 0;

        foreach ($after as $index => $module) {
            $cost += $module && $module !== ($before[$index] ?? null) ? $index + 1 : 0;
        }

        return $cost * (int) config('game.design.cost');
    }

    /**
     * Save the modules of a unit.
     *
     * @throws ValidationException
     */
    public function save(User $user, Unit $unit, array $modules)
    {
        DB::transaction(function () use ($user, $unit, $modules) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $design = UnitDesign::firstOrNew(['user_id' => $user->id, 'unit_id' => $unit->id]);
            $before = $design->modules();

            if (! $this->isEnabled()) {
                $this->fail('disabled');
            }

            if (! $user->hasUnit($unit)) {
                $this->fail('unit');
            }

            $slots = $this->slots($user);
            $available = array_diff(static::modulesFor($unit), array_diff(static::SWARM, $this->blueprints($user), $before));
            $after = [];

            foreach (array_keys(static::LEVELS) as $index) {
                // Closed slots stay as they are.
                $after[$index] = $index < $slots ? ($modules[$index] ?? null) : ($before[$index] ?? null);

                if ($index < $slots && $after[$index] && ! in_array($after[$index], $available, true)) {
                    $this->fail('module');
                }
            }

            if ($after === $before) {
                return;
            }

            if ($this->remaining($design)) {
                $this->fail('cooldown');
            }

            $cost = $this->cost($before, $after);

            if (! $user->hasEnergy($cost)) {
                $this->fail('energy');
            }

            if ($cost) {
                $user->decrementEnergy($cost);
            }

            $design->fill(array_combine(UnitDesign::SLOTS, $after) + ['changed_at' => Carbon::now()])->save();

            event(new UserUpdated($user->id));

            if ($user->current_id) {
                event(new PlanetUpdated($user->current_id));
            }
        });
    }

    /**
     * Bots choose modules for their behavior.
     */
    public function playBot(User $bot)
    {
        $slots = $this->slots($bot);

        if (! $this->isEnabled() || ! $slots || mt_rand(1, 20) > 1) {
            return;
        }

        $unit = $bot->units()->wherePivot('is_researched', true)->where('type', Unit::TYPE_FIGHTER)->inRandomOrder()->first();
        $design = $unit ? UnitDesign::firstOrNew(['user_id' => $bot->id, 'unit_id' => $unit->id]) : null;

        // They keep a good design.
        if (! $unit || array_filter(array_slice($design->modules(), 0, $slots), fn ($module) => ! $module) === []) {
            return;
        }

        $wishes = [$unit->attack > $unit->defense ? static::LASER : static::ARMOR, static::ENGINE, static::LIGHT];
        $modules = array_map(fn ($index) => $design->modules()[$index] ?? ($index < $slots ? $wishes[$index] : null), array_keys(static::LEVELS));

        if ($bot->energy > $this->cost($design->modules(), $modules) * 4 && ! $this->remaining($design)) {
            $this->save($bot, $unit, $modules);
        }
    }

    /**
     * Get the seconds until the next change.
     *
     * @return int
     */
    protected function remaining(?UnitDesign $design)
    {
        if (! $design?->changed_at) {
            return 0;
        }

        $endedAt = $design->changed_at->copy()->addSeconds(config('game.design.cooldown'));

        return $endedAt->isFuture() ? (int) ceil(Carbon::now()->diffInSeconds($endedAt, true)) : 0;
    }

    /**
     * @throws ValidationException
     */
    protected function fail($error)
    {
        throw ValidationException::withMessages(['design' => trans("messages.design.error.{$error}")]);
    }
}
