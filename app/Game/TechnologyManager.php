<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Models\Megastructure;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserTechnology;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * The technology tree. Everybody has the basics, later a player has to
 * choose one path.
 */
class TechnologyManager
{
    const MINING = 'mining';
    const STORAGE = 'storage';
    const ENERGY = 'energy';
    const ENGINE = 'engine';
    const CONSTRUCTION = 'construction';
    const TRAINING = 'training';
    const VAULT = 'vault';
    const HANGAR = 'hangar';
    const LABORATORY = 'laboratory';
    const FORTRESS = 'fortress';
    const COUNTER = 'counter';
    const ACADEMY = 'academy';

    const CARGO = 'cargo';
    const NETWORK = 'network';
    const REFINERY = 'refinery';
    const CONTRACT = 'contract';
    const CONVOY = 'convoy';
    const PURCHASE = 'purchase';

    const WEAPON = 'weapon';
    const PLUNDER = 'plunder';
    const ARMOR = 'armor';
    const DOCKYARD = 'dockyard';
    const ASSAULT = 'assault';
    const RECOVERY = 'recovery';

    const SENSOR = 'sensor';
    const JUMP = 'jump';
    const FIELDWORK = 'fieldwork';
    const HUNT = 'hunt';
    const CLOAK = 'cloak';
    const SALVAGE = 'salvage';

    const MAX_LEVEL = 5;

    /**
     * The needed level of the technology above.
     */
    const PARENT_LEVEL = 2;

    /**
     * The branches of the tree, each needs the one before.
     */
    const BASICS = [
        [self::MINING, self::STORAGE, self::VAULT],
        [self::ENERGY, self::ENGINE, self::HANGAR],
        [self::CONSTRUCTION, self::TRAINING, self::LABORATORY],
        [self::FORTRESS, self::COUNTER, self::ACADEMY],
    ];

    const PATHS = [
        'trader' => ['fa-balance-scale', [[self::CARGO, self::NETWORK, self::CONVOY], [self::REFINERY, self::CONTRACT, self::PURCHASE]]],
        'warrior' => ['fa-crosshairs', [[self::WEAPON, self::PLUNDER, self::ASSAULT], [self::ARMOR, self::DOCKYARD, self::RECOVERY]]],
        'explorer' => ['fa-compass', [[self::SENSOR, self::JUMP, self::CLOAK], [self::FIELDWORK, self::HUNT, self::SALVAGE]]],
    ];

    /**
     * The icon and the value of each level. It is a percentage, only the
     * network adds places on the market.
     */
    const TECHNOLOGIES = [
        self::MINING => ['fa-gem', 4],
        self::STORAGE => ['fa-warehouse', 5],
        self::ENERGY => ['fa-bolt', 4],
        self::ENGINE => ['fa-rocket', 3],
        self::CONSTRUCTION => ['fa-hammer', 3],
        self::TRAINING => ['fa-industry', 3],
        self::VAULT => ['fa-lock', 4],
        self::HANGAR => ['fa-layer-group', 3],
        self::LABORATORY => ['fa-atom', 3],
        self::FORTRESS => ['fa-chess-rook', 3],
        self::COUNTER => ['fa-eye-slash', 6],
        self::ACADEMY => ['fa-user-graduate', 6],
        self::CARGO => ['fa-boxes', 10],
        self::NETWORK => ['fa-store', 2],
        self::REFINERY => ['fa-fire', 4],
        self::CONTRACT => ['fa-file-signature', 20],
        self::CONVOY => ['fa-shipping-fast', 6],
        self::PURCHASE => ['fa-cubes', 2],
        self::WEAPON => ['fa-crosshairs', 3],
        self::PLUNDER => ['fa-hand-rock', 10],
        self::ARMOR => ['fa-shield-alt', 3],
        self::DOCKYARD => ['fa-tools', 5],
        self::ASSAULT => ['fa-fighter-jet', 4],
        self::RECOVERY => ['fa-first-aid', 4],
        self::SENSOR => ['fa-satellite-dish', 8],
        self::JUMP => ['fa-space-shuttle', 8],
        self::FIELDWORK => ['fa-star', 6],
        self::HUNT => ['fa-skull-crossbones', 6],
        self::CLOAK => ['fa-user-secret', 5],
        self::SALVAGE => ['fa-recycle', 8],
    ];

    /**
     * Get the path of a technology, the basics have none.
     *
     * @return string|null
     */
    public static function pathOf($type)
    {
        foreach (static::PATHS as $path => [, $branches]) {
            if (in_array($type, array_merge(...$branches), true)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * Get the technology which is needed first.
     *
     * @return string|null
     */
    public static function parentOf($type)
    {
        foreach (array_merge(static::BASICS, ...array_column(static::PATHS, 1)) as $branch) {
            if ($index = array_search($type, $branch, true)) {
                return $branch[$index - 1];
            }
        }

        return null;
    }

    /**
     * Get the names of all technologies.
     *
     * @return array
     */
    public static function names()
    {
        $types = array_keys(static::TECHNOLOGIES);

        return array_combine($types, array_map(fn ($type) => trans("messages.technology.types.{$type}.name"), $types));
    }

    /**
     * Get the names of the paths.
     *
     * @return array
     */
    public static function pathNames()
    {
        $paths = array_keys(static::PATHS);

        return array_combine($paths, array_map(fn ($path) => trans("messages.technology.paths.{$path}.name"), $paths));
    }

    /**
     * Get the values of all technologies which work for the player.
     *
     * @return array
     */
    public function values(?User $user)
    {
        $values = array_fill_keys(array_keys(static::TECHNOLOGIES), 0);

        if (! $user) {
            return $values;
        }

        foreach ($user->relationLoaded('technologies') ? $user->technologies : $user->technologies()->get() as $technology) {
            $path = static::pathOf($technology->type);

            if (isset($values[$technology->type]) && ($path === null || $path === $user->technology_path)) {
                $values[$technology->type] = static::TECHNOLOGIES[$technology->type][1] * $technology->level;
            }
        }

        return $values;
    }

    /**
     * Get the factor of a technology, for example 1.12.
     *
     * @return float
     */
    public function factor(?User $user, $type)
    {
        return 1 + $this->values($user)[$type] / 100;
    }

    /**
     * Get the factor of a technology which makes something smaller, for example 0.88.
     *
     * @return float
     */
    public function saving(?User $user, $type)
    {
        $saving = max(0, 1 - $this->values($user)[$type] / 100);

        // The planets with the focus on research help the laboratory.
        return $user && $type === static::LABORATORY ? $saving * $user->researchFactor() : $saving;
    }

    /**
     * Give the units the values of their owner.
     *
     * @param iterable|Unit $units
     * @param bool $hasDesign with the modules of the player
     * @param Movement|null $movement the fleet of the units, its commander makes them stronger
     *
     * @return iterable|Unit
     */
    public function tune(?User $user, $units, $hasDesign = true, ?Movement $movement = null)
    {
        $values = $this->values($user);
        $shipyard = app(MegastructureManager::class)->bonus($user, Megastructure::SHIPYARD);
        $designs = $hasDesign ? app(DesignManager::class)->factors($user) : [];

        foreach ($units instanceof Unit ? [$units] : $units as $unit) {
            $isFighter = in_array($unit->type, [Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER]);
            $isPioneer = in_array($unit->type, [Unit::TYPE_SCOUT, Unit::TYPE_SETTLER]);

            $isTransporter = $unit->type == Unit::TYPE_TRANSPORTER;
            $design = $designs[$unit->id] ?? [];

            $modifiers = [
                'speed_factor' => 1 + ($values[static::ENGINE] + ($isPioneer ? $values[static::JUMP] : 0)
                    + ($isFighter ? $values[static::ASSAULT] : 0) + ($isTransporter ? $values[static::CONVOY] : 0)) / 100,
                'attack_factor' => 1 + $values[static::WEAPON] / 100,
                'defense_factor' => 1 + $values[static::ARMOR] / 100,
                'detection_factor' => 1 + $values[static::SENSOR] / 100,
                'capacity_factor' => 1 + ($isFighter ? $values[static::PLUNDER] : 0) / 100
                    + (in_array($unit->type, [Unit::TYPE_TRANSPORTER, Unit::TYPE_MINER]) ? $values[static::CARGO] : 0) / 100,
                'time_factor' => (1 - ($values[static::TRAINING] + ($isFighter ? $values[static::DOCKYARD] : 0)) / 100) * (1 - $shipyard),
            ];

            foreach ($design as $name => $factor) {
                $modifiers["{$name}_factor"] *= $factor;
            }

            $unit->applyModifiers($modifiers);
        }

        // Without a fleet these are the drones which the player is sending right now.
        $commanderManager = app(CommanderManager::class);
        $commanderManager->lead(
            $movement ? $movement->commander : $commanderManager->chosen($user), $units instanceof Unit ? [$units] : $units
        );

        return $units;
    }

    /**
     * Get the energy for the level.
     *
     * @return int
     */
    public function cost($type, $level)
    {
        $cost = static::pathOf($type) === null
            ? 2000 * 2.5 ** ($level - 1)
            : 10000 * 2.2 ** ($level - 1);

        return (int) (round($cost * config('game.technology.cost_factor') / 100) * 100);
    }

    /**
     * Get the seconds for the level. The laboratory of the player makes it faster.
     *
     * @return int
     */
    public function time($type, $level, ?User $user = null)
    {
        $time = static::pathOf($type) === null
            ? 600 * 2.2 ** ($level - 1)
            : 3600 * 2 ** ($level - 1);

        return (int) max(1, round(
            $time * config('game.technology.time_factor') * $this->saving($user, static::LABORATORY) / config('app.speed')
        ));
    }

    /**
     * Get the whole tree for the player.
     *
     * @return array
     */
    public function state(User $user)
    {
        $technologies = $user->technologies()->get()->keyBy('type');
        $running = $technologies->firstWhere('ended_at', '!=', null);
        $count = $this->basicLevel($technologies);
        $needed = (int) config('game.technology.path_level');

        // The laboratory works for every time in the tree, so it is only asked once.
        $user = (clone $user)->setRelation('technologies', $technologies->values());

        $branches = fn ($branches) => array_map(
            fn ($branch) => array_map(fn ($type) => $this->transform($user, $type, $technologies), $branch), $branches
        );

        return [
            'is_enabled' => (bool) config('game.technology.is_enabled'),
            'basics' => $branches(static::BASICS),
            'path' => $user->technology_path,
            'paths' => array_map(fn ($path) => [
                'key' => $path,
                'icon' => static::PATHS[$path][0],
                'image' => NewsManager::image("path-{$path}"),
                'name' => trans("messages.technology.paths.{$path}.name"),
                'description' => trans("messages.technology.paths.{$path}.description"),
                'branches' => $branches(static::PATHS[$path][1]),
            ], array_keys(static::PATHS)),
            'level' => $count,
            'path_level' => $needed,
            'can_choose' => $count >= $needed,
            'change_cost' => $user->technology_path ? (int) config('game.technology.change_cost') : 0,
            'solarion' => (int) $user->solarion,
            'running' => $running ? [
                'type' => $running->type,
                'name' => trans("messages.technology.types.{$running->type}.name"),
                'level' => $running->level + 1,
                'remaining' => $running->remaining,
            ] : null,
        ];
    }

    /**
     * Get the next step the bot could research.
     *
     * @return array
     */
    public function available(User $user)
    {
        $state = $this->state($user);

        if (! $state['is_enabled'] || $state['running']) {
            return [];
        }

        $branches = $state['basics'];

        foreach ($state['paths'] as $path) {
            if ($path['key'] === $state['path']) {
                $branches = array_merge($branches, $path['branches']);
            }
        }

        return array_values(array_filter(array_merge(...$branches), fn ($item) => $item['is_available']));
    }

    /**
     * Start the research of the next level.
     */
    public function create(User $user, $type)
    {
        $this->change($user, function (User $user) use ($type) {
            $item = collect($this->available($user))->firstWhere('type', $type);

            if (! $item || ! $user->hasEnergy($item['cost'])) {
                throw new BadRequestHttpException();
            }

            $user->decrementEnergy($item['cost']);

            UserTechnology::updateOrCreate(['user_id' => $user->id, 'type' => $type], [
                'ended_at' => Carbon::now()->addSeconds($item['time']),
            ]);
        });
    }

    /**
     * Cancel the research. The energy for the rest of the time comes back.
     */
    public function cancel(User $user)
    {
        $this->change($user, function (User $user) {
            $technology = $user->technologies()->whereNotNull('ended_at')->lockForUpdate()->first();

            if (! $technology || $technology->isExpired()) {
                throw new BadRequestHttpException();
            }

            $level = $technology->level + 1;

            $user->incrementEnergy((int) round(
                $this->cost($technology->type, $level) * min(1, $technology->remaining / $this->time($technology->type, $level, $user))
            ));

            $technology->update(['ended_at' => null]);
        });
    }

    /**
     * Choose the path. The levels of the other paths stay, but do not work.
     */
    public function choose(User $user, $path)
    {
        $this->change($user, function (User $user) use ($path) {
            $state = $this->state($user);

            $isAllowed = isset(static::PATHS[$path])
                && $state['is_enabled']
                && $state['can_choose']
                && $path !== $user->technology_path
                && $state['change_cost'] <= $user->solarion
                && ! ($state['running'] && static::pathOf($state['running']['type']) !== null);

            if (! $isAllowed) {
                throw new BadRequestHttpException();
            }

            if (! $user->technology_path) {
                app(NewsManager::class)->path($user, $path);
            }

            $user->update([
                'technology_path' => $path,
                'solarion' => $user->solarion - $state['change_cost'],
            ]);
        });
    }

    /**
     * Finish the research.
     */
    public function finish(UserTechnology $technology)
    {
        // Somebody else was faster.
        if (! $technology->ended_at) {
            return;
        }

        $technology->update([
            'level' => min(static::MAX_LEVEL, $technology->level + 1),
            'ended_at' => null,
        ]);

        $user = User::findOrFail($technology->user_id);
        $user->incrementExperience((int) round($this->cost($technology->type, $technology->level) / 4));

        app(DiscordManager::class)->notify($user, 'research', trans('messages.discord.technology', [
            'name' => trans("messages.technology.types.{$technology->type}.name"),
            'level' => $technology->level,
        ]));

        $this->sync($technology->user_id);
    }

    /**
     * Calculate the planets with the new levels.
     */
    public function sync($userId)
    {
        Planet::where('user_id', $userId)->orderBy('id')->get()->each(
            fn (Planet $planet) => app(StateManager::class)->syncPlanet($planet)
        );

        $this->refresh(User::find($userId));
    }

    /**
     * Change something of the player, but only once at the same time.
     */
    protected function change(User $user, callable $callback)
    {
        DB::transaction(function () use ($user, $callback) {
            $user = User::whereKey($user->id)->lockForUpdate()->first();

            $callback($user);

            $this->refresh($user);
        });
    }

    /**
     * The open pages load the new values.
     */
    protected function refresh(User $user)
    {
        event(new UserUpdated($user->id));

        if ($user->current_id) {
            event(new PlanetUpdated($user->current_id));
        }
    }

    /**
     * Get the sum of the levels of the basics.
     *
     * @return int
     */
    protected function basicLevel($technologies)
    {
        return (int) $technologies->whereIn('type', array_merge(...static::BASICS))->sum('level');
    }

    /**
     * @return array
     */
    protected function transform(User $user, $type, $technologies)
    {
        [$icon, $value] = static::TECHNOLOGIES[$type];

        $level = (int) $technologies->get($type)?->level;
        $path = static::pathOf($type);
        $parent = static::parentOf($type);
        $isDone = $level >= static::MAX_LEVEL;
        $hasParent = ! $parent || (int) $technologies->get($parent)?->level >= static::PARENT_LEVEL;
        $effect = fn ($level) => trans("messages.technology.types.{$type}.effect", ['value' => $value * $level]);

        return [
            'type' => $type,
            'icon' => $icon,
            'image' => NewsManager::image("technology-{$type}"),
            'name' => trans("messages.technology.types.{$type}.name"),
            'level' => $level,
            'max_level' => static::MAX_LEVEL,
            'effect' => $level ? $effect($level) : null,
            'next_effect' => $isDone ? null : $effect($level + 1),
            'cost' => $isDone ? null : $this->cost($type, $level + 1),
            'time' => $isDone ? null : $this->time($type, $level + 1, $user),
            'requirement' => $hasParent ? null : trans('messages.technology.requirement', [
                'name' => trans("messages.technology.types.{$parent}.name"),
                'level' => static::PARENT_LEVEL,
            ]),
            'is_available' => ! $isDone && $hasParent && ($path === null || $path === $user->technology_path),
        ];
    }
}
