<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Bounds;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Everything that happens between the planets: who sees which fleet, who can
 * still catch it, the fights in space and the escorts of the convoys.
 */
class FleetManager
{
    /**
     * The players who fought against each other are enemies for some days.
     */
    const ENEMY_DAYS = 7;

    /**
     * The maximum count of the fleets on the starmap.
     */
    const MAP_LIMIT = 250;

    /**
     * Not all of them are in the range of the sensors.
     */
    const SEARCH_LIMIT = 1000;

    /**
     * The maximum count in one part of the list.
     */
    const LIST_LIMIT = 100;

    /**
     * An escort goes home on its own if its convoy did not take care of it.
     */
    const RELEASE_AFTER = 120;

    const COMBAT_TYPES = [Unit::TYPE_FIGHTER, Unit::TYPE_HEAVY_FIGHTER];

    /**
     * The enemies of the users who already asked for them.
     *
     * @var array
     */
    protected $enemies = [];

    /**
     * The targets of the users who already asked for them.
     *
     * @var array
     */
    protected $targets = [];

    public function __construct(
        protected StorageManager $storageManager,
        protected TechnologyManager $technologyManager,
        protected FairnessManager $fairnessManager,
        protected SensorManager $sensorManager
    ) {
    }

    /**
     * Get the fleets which the user can see on this part of the starmap. From
     * far away only the ones which matter to the user are shown.
     */
    public function inBounds(User $user, Bounds $bounds, $isFar = false)
    {
        $x = ['coalesce(movements.start_x, start_planets.x)', 'coalesce(movements.end_x, end_planets.x)', 'movements.via_x', 'movements.out_x'];
        $y = ['coalesce(movements.start_y, start_planets.y)', 'coalesce(movements.end_y, end_planets.y)', 'movements.via_y', 'movements.out_y'];

        // "+ 0" keeps SQLite from comparing the numbers as text.
        $query = Movement::query()
            ->select('movements.*')
            ->join('planets as start_planets', 'start_planets.id', '=', 'movements.start_id')
            ->join('planets as end_planets', 'end_planets.id', '=', 'movements.end_id')
            ->where('movements.is_joined', false)
            ->where('movements.ended_at', '>', Carbon::now());

        foreach ([[$x, $bounds->minX(), $bounds->maxX()], [$y, $bounds->minY(), $bounds->maxY()]] as [$columns, $min, $max]) {
            foreach (['>=' => $min, '<=' => $max] as $operator => $value) {
                $query->whereRaw(
                    Universe::sql('('.implode(' or ', array_map(fn ($column) => "{$column} {$operator} ? + 0", $columns)).')'),
                    array_fill(0, count($columns), (float) $value)
                );
            }
        }

        return $this->visibleTo($query, $user)
            ->with('start.user', 'end.user', 'user', 'units', 'resources')
            // The own fleets are never cut off.
            ->orderByRaw(Universe::sql('case when movements.user_id = ? then 0 else 1 end'), [$user->id])
            ->orderBy('movements.ended_at')
            ->limit(static::SEARCH_LIMIT)
            ->get()
            ->filter(fn (Movement $movement) => ! $isFar || $this->isFriend($user, $movement->user) || $this->isThreat($user, $movement))
            ->filter(fn (Movement $movement) => $this->isInRange($user, $movement) && ! $this->isHidden($user, $movement))
            ->take(static::MAP_LIMIT)
            ->values();
    }

    /**
     * Get the own fleets, the ones of the friends and the attacks on all of them.
     *
     * @return Collection[]
     */
    public function overview(User $user)
    {
        $companions = $user->companions()->pluck('id')->all();

        $query = fn () => Movement::with('start.user', 'end.user', 'user.alliance', 'commander', 'units', 'resources', 'target.end.user', 'target.user', 'guarded.user', 'megastructure', 'moon.planet')
            ->withCount('partners')
            ->where('movements.ended_at', '>', Carbon::now())
            ->orderBy('movements.ended_at')
            ->orderBy('movements.id')
            ->limit(static::LIST_LIMIT);

        $threats = $query()->whereKey($user->findIncomingUserAttackMovements()->modelKeys())->get()
            ->merge($this->attacks($query(), $user, $companions)->get())
            ->sortBy('ended_at')
            ->values();

        return [
            'threats' => $threats,
            'own' => $query()->where('user_id', $user->id)->get(),
            'friends' => $companions ? $query()->whereIn('user_id', $companions)->where('is_joined', false)->get() : collect(),
        ];
    }

    /**
     * Count the fleets for the menu.
     *
     * @return array
     */
    public function note(User $user)
    {
        return [
            'own' => Movement::where('user_id', $user->id)->where('is_joined', false)->where('ended_at', '>', Carbon::now())->count(),
            'threats' => $this->attacks(
                Movement::where('ended_at', '>', Carbon::now()), $user, $user->companions()->pluck('id')->all()
            )->count(),
        ];
    }

    /**
     * Only the attacks of strangers on the planets of the player and the friends.
     */
    protected function attacks(Builder $query, User $user, array $companions)
    {
        $ids = [$user->id, ...$companions];

        return $query->whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])
            ->whereNotIn('user_id', $ids)
            ->whereIn('end_id', Planet::whereIn('user_id', $ids)->select('id'));
    }

    /**
     * Get the ranges of the sensors on this part of the starmap.
     *
     * @return array
     */
    public function sensors(User $user, Bounds $bounds)
    {
        return $this->sensorManager->features($user, $bounds);
    }

    /**
     * Find a fleet which is visible to the user.
     */
    public function find(User $user, $id)
    {
        $movement = $this->visibleTo(Movement::query(), $user)
            ->with('start.user', 'end.user', 'user.alliance', 'units', 'resources')
            ->whereKey($id)
            ->first();

        if (! $movement || $this->isHidden($user, $movement)) {
            return null;
        }

        // The radar reports the attacks and the contracts show the convoys everywhere.
        return $this->isInRange($user, $movement) || $this->isThreat($user, $movement) || $this->canEscort($user, $movement)
            ? $movement
            : null;
    }

    /**
     * Do the sensors reach the fleet? The own fleets, the ones of the friends and all
     * attacks on them always report their position.
     *
     * @return bool
     */
    protected function isInRange(User $user, Movement $movement)
    {
        return $this->isFriend($user, $movement->user)
            || $this->isThreat($user, $movement)
            || $this->sensorManager->canSee($user, ...$movement->position())
            || in_array($movement->id, $this->targets($user));
    }

    /**
     * Get the fleets which the own fleets follow.
     *
     * @return array
     */
    protected function targets(User $user)
    {
        return $this->targets[$user->id] ??= Movement::where('user_id', $user->id)->whereNotNull('target_id')->pluck('target_id')->all();
    }

    /**
     * A nebula hides the fleets of strangers, but nobody attacks out of the dark.
     *
     * @return bool
     */
    protected function isHidden(User $user, Movement $movement)
    {
        return ! $this->isFriend($user, $movement->user)
            && ! $this->isThreat($user, $movement)
            && (app(DiscoveryManager::class)->isHidden($movement) || app(DesignManager::class)->isStealthy($movement));
    }

    /**
     * Nobody sees the scouts of the others.
     */
    protected function visibleTo(Builder $query, User $user)
    {
        return $query->where(function (Builder $query) use ($user) {
            $query->where('movements.type', '!=', Movement::TYPE_SCOUT)
                ->orWhere('movements.user_id', $user->id)
                ->orWhereIn('movements.user_id', $user->companions()->select('id'));
        });
    }

    /**
     * Get the relation of the user to the fleet.
     *
     * @return string own, ally, hostile or neutral
     */
    public function status(User $user, Movement $movement)
    {
        if ($movement->user_id == $user->id) {
            return 'own';
        }

        if ($user->isCompanionOf($movement->user)) {
            return 'ally';
        }

        return $this->isThreat($user, $movement) || in_array($movement->user_id, $this->enemies($user))
            ? 'hostile'
            : 'neutral';
    }

    /**
     * Is the fleet on the way to fight against the user or an ally?
     */
    public function isThreat(User $user, Movement $movement)
    {
        if ($movement->isAttack()) {
            return $this->isFriend($user, $movement->end->user);
        }

        if ($movement->type == Movement::TYPE_SIEGE) {
            return app(SiegeManager::class)->isThreat($user, $movement);
        }

        if ($movement->type == Movement::TYPE_MOON) {
            return app(MoonManager::class)->isThreat($user, $movement);
        }

        if ($movement->type == Movement::TYPE_JOIN) {
            return $this->isFriend($user, $movement->target?->end->user);
        }

        return $movement->type == Movement::TYPE_INTERCEPT
            && $this->isFriend($user, $movement->target?->user);
    }

    public function isFriend(User $user, ?User $other)
    {
        return $other && ($user->id == $other->id || $user->isCompanionOf($other));
    }

    protected function enemies(User $user)
    {
        return $this->enemies[$user->id] ??= BattleLog::where('type', '!=', BattleLog::TYPE_SCOUT)
            ->where('created_at', '>=', Carbon::now()->subDays(static::ENEMY_DAYS))
            ->whereNotNull('defender_id')
            ->where(fn ($query) => $query->where('attacker_id', $user->id)->orWhere('defender_id', $user->id))
            ->toBase()
            ->get(['attacker_id', 'defender_id'])
            ->map(fn ($row) => $row->attacker_id == $user->id ? $row->defender_id : $row->attacker_id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Get the ship which represents the fleet.
     */
    public function leader(Movement $movement)
    {
        $units = $movement->units;

        if ($movement->isConvoy() && $transporter = $units->firstWhere('type', Unit::TYPE_TRANSPORTER)) {
            return $transporter;
        }

        return $units->sortByDesc(fn (Unit $unit) => $unit->pivot->quantity * $unit->supply)->first();
    }

    /**
     * What can the user do with the fleet?
     *
     * @return array the action (defend, raid, escort or null) and the reason if it is impossible
     */
    public function action(User $user, Movement $movement)
    {
        $status = $this->status($user, $movement);

        if (in_array($status, ['own', 'ally']) && $action = app(GroupManager::class)->action($user, $movement)) {
            return $action;
        }

        if (! config('game.convoy.is_enabled')) {
            return [null, 'disabled'];
        }

        if (in_array($status, ['own', 'ally'])) {
            return $movement->isConvoy() ? ['escort', null] : [null, null];
        }

        if ($movement->isHostile()) {
            return $this->isThreat($user, $movement) ? ['defend', null] : [null, 'foreign'];
        }

        if (! $movement->isConvoy()) {
            return [null, 'no_cargo'];
        }

        if (app(CouncilManager::class)->isTruce(...$movement->position())) {
            return [null, 'truce'];
        }

        $reason = $this->fairnessManager->blockReason($user, $movement->user);

        return $reason ? [null, $reason] : ['raid', null];
    }

    /**
     * Get the seconds until a ship from this position catches the fleet.
     *
     * @return int|null
     */
    public function secondsToMeet(Movement $movement, $x, $y, $speed)
    {
        $remaining = $movement->remaining;

        if ($remaining < 2 || $speed <= 0) {
            return null;
        }

        // Behind a wormhole the fleet flies on from another place.
        foreach ($movement->segments() as [$start, $end, $from, $to]) {
            if ($to <= 0) {
                continue;
            }

            $seconds = $this->secondsToSegment($start, $end, $from, $to, $x, $y, $speed / $this->secondsPerPixel());

            if ($seconds !== null) {
                return $seconds < $remaining ? $seconds : null;
            }
        }

        return null;
    }

    /**
     * Get the seconds until ships can meet the fleet on a straight part of its way.
     *
     * @return int|null
     */
    protected function secondsToSegment(array $start, array $end, $from, $to, $x, $y, $pixelsPerSecond)
    {
        $duration = max(0.001, $to - $from);
        $velocityX = ($end[0] - $start[0]) / $duration;
        $velocityY = ($end[1] - $start[1]) / $duration;

        // Where the fleet would be now if it had always been on this part.
        $deltaX = $start[0] - $velocityX * $from - $x;
        $deltaY = $start[1] - $velocityY * $from - $y;

        // Solve |delta + velocity * t| = pixelsPerSecond * t
        $a = $velocityX ** 2 + $velocityY ** 2 - $pixelsPerSecond ** 2;
        $b = 2 * ($deltaX * $velocityX + $deltaY * $velocityY);
        $c = $deltaX ** 2 + $deltaY ** 2;

        // The first moment on this part at which the ships could already be there.
        $first = max(1, $from);
        $isThere = fn ($time) => $a * $time ** 2 + $b * $time + $c <= 0;

        if ($isThere($first)) {
            $seconds = $first;
        } elseif (abs($a) < 1e-9) {
            $seconds = $b < 0 ? -$c / $b : null;
        } else {
            $root = $b ** 2 - 4 * $a * $c;

            $seconds = $root < 0 ? null : collect([(-$b - sqrt($root)) / (2 * $a), (-$b + sqrt($root)) / (2 * $a)])
                ->filter(fn ($value) => $value >= $first)
                ->min();
        }

        return $seconds === null || $seconds > $to ? null : max(1, (int) ceil($seconds));
    }

    protected function secondsPerPixel()
    {
        return max(1, (float) config('game.movement.time_offset')) / Planet::AU_PER_PIXEL;
    }

    /**
     * Get the combat ships on the planets of the user and when they catch the fleet.
     */
    public function hangars(User $user, Movement $movement)
    {
        $user->loadMissing('units');
        $isJoin = $this->action($user, $movement)[0] === 'join';

        return $user->planets()->with('populations.unit')->get()->map(function (Planet $planet) use ($user, $movement, $isJoin) {
            $units = $this->storageManager->hangar($planet, $user, static::COMBAT_TYPES);

            return [
                'id' => $planet->id,
                'name' => $planet->display_name,
                'resource_id' => $planet->resource_id,
                'is_current' => $planet->id == $user->current_id,
                'units' => $units->map(fn (Unit $unit) => [
                    'id' => $unit->id,
                    'name' => $unit->translation('name'),
                    'quantity' => (int) $unit->available,
                    'attack' => (int) $unit->attack,
                    'defense' => (int) $unit->defense,
                    'capacity' => (int) $unit->capacity,
                    'seconds' => $isJoin
                        ? app(GroupManager::class)->seconds($movement, $planet, $unit->speed)
                        : $this->secondsToMeet($movement, $planet->x, $planet->y, $unit->speed),
                ])->values(),
            ];
        })
            ->filter(fn ($planet) => $planet['units']->isNotEmpty())
            ->sortBy(fn ($planet) => $planet['units']->min(fn ($unit) => $unit['seconds'] ?? PHP_INT_MAX))
            ->values();
    }

    /**
     * Get the fleets which already follow the fleet.
     */
    public function followers(Movement $movement, $type)
    {
        return Movement::with('user', 'units')
            ->where('target_id', $movement->id)
            ->where('type', $type)
            ->orderBy('ended_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Send ships from a planet to the fleet.
     */
    public function send(User $user, $movementId, $planetId, Collection $quantities, $isMercenary = false)
    {
        return DB::transaction(function () use ($user, $movementId, $planetId, $quantities, $isMercenary) {
            Movement::whereKey($movementId)->lockForUpdate()->first();
            $target = $this->find($user, $movementId);

            if (! $target || $target->remaining < 2) {
                $this->fail('gone');
            }

            [$action, $reason] = $this->action($user, $target);

            if ($isMercenary) {
                [$action, $reason] = $this->canEscort($user, $target) ? ['escort', null] : [null, 'no_contract'];
            }

            if (! $action) {
                $this->fail($reason ? "reason_{$reason}" : 'gone');
            }

            $planet = $user->planets()->whereKey($planetId)->first() ?: $this->fail('no_ships');
            $planet->setRelation('user', $user);

            $units = Unit::findAllByIds($quantities->keys());

            if ($units->isEmpty() || $units->count() != $quantities->count()) {
                $this->fail('no_ships');
            }

            foreach ($units as $unit) {
                if (! in_array($unit->type, static::COMBAT_TYPES) || ! $this->storageManager->hasPopulation($planet, $unit, $quantities->get($unit->id))) {
                    $this->fail('no_ships');
                }
            }

            $this->technologyManager->tune($user, $units);

            if ($action === 'join') {
                return app(GroupManager::class)->join($user, $target, $planet, $units, $quantities);
            }

            $seconds = $this->secondsToMeet($target, $planet->x, $planet->y, $units->min('speed'));

            if (! $seconds) {
                $this->fail('too_late');
            }

            $isEscort = $action === 'escort';
            $meetAt = Carbon::now()->addSeconds($seconds);
            $partners = $isEscort ? collect() : $this->partners($user, $target);

            // The fleets of an alliance wait for each other and strike together.
            $meetAt = $partners->pluck('ended_at')->push($meetAt)->max()->copy();
            [$x, $y] = $target->position($meetAt);

            $movement = Movement::create([
                'start_id' => $planet->id,
                'end_id' => $planet->id,
                'user_id' => $user->id,
                'type' => $isEscort ? Movement::TYPE_ESCORT : Movement::TYPE_INTERCEPT,
                'target_id' => $target->id,
                'end_x' => $x,
                'end_y' => $y,
                'ended_at' => $meetAt,
            ]);

            foreach ($units as $unit) {
                $this->storageManager->decrementPopulation($planet, $unit, $quantities->get($unit->id));
                $movement->units()->attach($unit->id, ['quantity' => $quantities->get($unit->id)]);
            }

            foreach ($partners as $partner) {
                $partner->update(['end_x' => $x, 'end_y' => $y, 'ended_at' => $meetAt]);
                event(new UserUpdated($partner->user_id));
            }

            if ($action === 'raid') {
                $this->fairnessManager->attack($user, $target->user);

                app(VoiceManager::class)->say($target->user, VoiceManager::ATTACK, 'raid');
                app(DiscordManager::class)->notify($target->user, 'attack', trans('messages.fleet.raid_title'), trans('messages.fleet.raid_text', [
                    'time' => $meetAt->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
                ]));
            }

            app(MovementManager::class)->launch($movement);
            event(new UserUpdated($target->user_id));

            return $movement;
        });
    }

    /**
     * Get the fleets of the user and the alliance which are after the same fleet.
     */
    protected function partners(User $user, Movement $target)
    {
        return $this->followers($target, Movement::TYPE_INTERCEPT)
            ->filter(fn (Movement $movement) => $movement->remaining > 0 && $this->isFriend($user, $movement->user));
    }

    /**
     * The fleet has reached the point where it meets the other one.
     *
     * @return bool should the movement be deleted?
     */
    public function arrive(Movement $movement)
    {
        $target = $movement->is_joined ? null : Movement::whereKey($movement->target_id)->lockForUpdate()->first();

        if (! $target) {
            $this->sendHome($movement);

            return true;
        }

        if ($movement->type == Movement::TYPE_ESCORT) {
            if (! $this->canEscort($movement->user, $target)) {
                $this->sendHome($movement);

                return true;
            }

            $movement->update(['is_joined' => true, 'ended_at' => $target->ended_at->copy()->addSeconds(static::RELEASE_AFTER)]);

            return false;
        }

        // The players could have become allies in the meantime.
        if ($this->isFriend($movement->user, $target->user) || ! $this->isAllowed($movement->user, $target)) {
            $this->sendHome($movement);

            return true;
        }

        $this->battle($movement, $target);

        return true;
    }

    protected function isAllowed(User $user, Movement $target)
    {
        return in_array($this->action($user, $target)[0], ['defend', 'raid']);
    }

    /**
     * All fleets which arrive together fight together.
     */
    protected function battle(Movement $movement, Movement $target)
    {
        $attackers = Movement::with('user', 'units')
            ->where('target_id', $target->id)
            ->where('type', Movement::TYPE_INTERCEPT)
            ->where('ended_at', '<=', $movement->ended_at)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->filter(fn (Movement $other) => $other->id == $movement->id || $this->isFriend($movement->user, $other->user))
            ->values();

        $escorts = Movement::with('user', 'units')
            ->where('target_id', $target->id)
            ->where('type', Movement::TYPE_ESCORT)
            ->where('is_joined', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $target->load('user', 'units', 'resources', 'start', 'end');
        $defenders = $escorts->concat([$target]);

        $attack = $attackers->sum(fn (Movement $fleet) => $this->strength($fleet, 'attack'));
        $defense = $defenders->sum(fn (Movement $fleet) => $this->strength($fleet, 'defense'));
        $ratio = $defense > 0 ? $attack / $defense : INF;
        $isWon = $ratio >= 1;

        // The same formula as in the battles for the planets.
        $attackerRate = $isWon ? ($ratio === INF ? 0 : $ratio ** -1.5) : 1;
        $defenderRate = $isWon ? 1 : $ratio ** 1.5;

        $attackerLosses = $attackers->mapWithKeys(fn (Movement $fleet) => [$fleet->id => $this->losses($fleet, $attackerRate)]);
        $loot = $isWon && ! $target->isHostile() ? $this->loot($attackers, $attackerLosses, $target) : null;
        $defenderLosses = $defenders->mapWithKeys(fn (Movement $fleet) => [
            $fleet->id => $this->losses($fleet, $defenderRate, $fleet->is($target) && $loot ? $loot['share'] : null),
        ]);

        $this->command($attackers, $defenders, $ratio, $isWon);
        $this->report($attackers, $attackerLosses, $defenders, $defenderLosses, $target, $loot, $isWon);

        app(DiscoveryManager::class)->debris(
            $attackers->sum(fn (Movement $fleet) => $this->lostValue($fleet, $attackerLosses))
                + $defenders->sum(fn (Movement $fleet) => $this->lostValue($fleet, $defenderLosses)),
            ...$movement->destination()
        );

        foreach ($attackers as $fleet) {
            $this->applyLosses($fleet, $attackerLosses[$fleet->id]);
            $this->sendHome($fleet, $loot['fleets'][$fleet->id] ?? []);

            if (! $fleet->is($movement)) {
                $fleet->delete();
            }
        }

        foreach ($defenders as $fleet) {
            if (! $this->applyLosses($fleet, $defenderLosses[$fleet->id])) {
                $fleet->delete();
            }

            event(new UserUpdated($fleet->user_id));
        }

        foreach ($attackers->pluck('user_id')->unique() as $userId) {
            event(new UserUpdated($userId));
        }

        // Without the convoy there is nothing left to protect.
        if (! $target->exists) {
            app(ContractManager::class)->settleEscort($target, collect());

            foreach ($escorts->where('exists', true) as $escort) {
                [$escort->end_x, $escort->end_y] = $target->position();
                $this->sendHome($escort);
                $escort->delete();
            }
        } elseif ($loot) {
            foreach ($target->resources as $resource) {
                $quantity = $resource->pivot->quantity - ($loot['total'][$resource->id] ?? 0);

                $quantity > 0
                    ? $target->resources()->updateExistingPivot($resource->id, ['quantity' => $quantity])
                    : $target->resources()->detach($resource->id);
            }
        }

        // The attack on the planet is not on its way anymore.
        if (! $target->exists && $target->end->user_id) {
            event(new UserUpdated($target->end->user_id));
        }
    }

    /**
     * Get the energy value of the lost units.
     *
     * @return int
     */
    public function lostValue(Movement $fleet, Collection $losses)
    {
        return $fleet->units->sum(fn (Unit $unit) => $losses[$fleet->id][$unit->id] * $unit->getRawOriginal('train_cost'));
    }

    /**
     * The commanders of both sides learn from the fight.
     *
     * @param float $ratio the attack compared with the defense
     */
    public function command(Collection $attackers, Collection $defenders, $ratio, $isWon)
    {
        $manager = app(CommanderManager::class);

        $attackers->each(fn (Movement $fleet) => $manager->fought($fleet, 1 / max(0.01, $ratio), $isWon, ! $isWon));
        $defenders->each(fn (Movement $fleet) => $manager->fought($fleet, min(100, $ratio), ! $isWon, $isWon));
    }

    public function strength(Movement $fleet, $attribute)
    {
        return $this->technologyManager->tune($fleet->user, $fleet->units, movement: $fleet)
            ->sum(fn (Unit $unit) => $unit->{$attribute} * $unit->pivot->quantity);
    }

    /**
     * Get the lost ships. The transporters of a convoy can escape with the rest of the cargo.
     */
    public function losses(Movement $fleet, $rate, $transporterRate = null)
    {
        $rate = app(RepairManager::class)->rate($rate, $fleet->units->map(fn (Unit $unit) => [$unit, $unit->pivot->quantity]), $fleet);

        return $fleet->units->mapWithKeys(fn (Unit $unit) => [
            $unit->id => (int) ($transporterRate !== null && $unit->type == Unit::TYPE_TRANSPORTER
                ? floor($unit->pivot->quantity * $transporterRate)
                : round($unit->pivot->quantity * $rate)),
        ]);
    }

    /**
     * Divide the loot by the free capacity of the winners.
     */
    protected function loot(Collection $attackers, Collection $losses, Movement $target)
    {
        $capacities = $attackers->mapWithKeys(fn (Movement $fleet) => [
            $fleet->id => $fleet->units->sum(fn (Unit $unit) => $unit->capacity * ($unit->pivot->quantity - $losses[$fleet->id][$unit->id])),
        ]);
        $capacity = $capacities->sum();
        $cargo = $target->resources->sum('pivot.quantity');
        $amount = min($capacity, $cargo * min(100, max(0, config('game.convoy.loot_share'))) / 100);
        $loot = ['share' => $cargo ? $amount / $cargo : 0, 'total' => [], 'fleets' => []];

        if ($amount <= 0) {
            return $loot;
        }

        foreach ($target->resources as $resource) {
            $quantity = $resource->pivot->quantity * $loot['share'];

            foreach ($capacities as $id => $value) {
                $part = (int) floor($quantity * $value / $capacity);

                if ($part > 0) {
                    $loot['fleets'][$id][$resource->id] = $part;
                    $loot['total'][$resource->id] = ($loot['total'][$resource->id] ?? 0) + $part;
                }
            }
        }

        return $loot;
    }

    /**
     * Every attacker gets an own report.
     */
    protected function report($attackers, $attackerLosses, $defenders, $defenderLosses, Movement $target, $loot, $isWon)
    {
        $lost = $this->total($defenders, $defenderLosses);
        $strongest = $attackers->sortByDesc(fn (Movement $fleet) => $this->strength($fleet, 'attack'))->first();

        foreach ($attackers->groupBy('user_id') as $fleets) {
            $fleet = $fleets->first();
            $battleLog = BattleLog::create([
                'attacker_id' => $fleet->user_id,
                'defender_id' => $target->user_id,
                'start_id' => $fleet->start_id,
                'end_id' => $target->start_id,
                'start_name' => $fleet->start->display_name,
                'end_name' => trans(! $target->isConvoy() ? 'messages.fleet.log_fleet' : 'messages.fleet.log_convoy', [
                    'user' => $target->user->username,
                ]),
                'type' => BattleLog::TYPE_SPACE,
                'winner' => $isWon ? BattleLog::WINNER_ATTACKER : BattleLog::WINNER_DEFENDER,
            ]);

            foreach ([BattleLog::OWNER_ATTACKER => $this->total($fleets, $attackerLosses), BattleLog::OWNER_DEFENDER => $lost] as $owner => $units) {
                foreach ($units as $unitId => $values) {
                    $battleLog->units()->attach($unitId, ['owner' => $owner] + $values);
                }
            }

            foreach ($loot ? $target->resources : [] as $resource) {
                $quantity = $fleets->sum(fn (Movement $item) => $loot['fleets'][$item->id][$resource->id] ?? 0);

                if ($quantity) {
                    $battleLog->resources()->attach($resource->id, ['quantity' => $resource->pivot->quantity, 'losses' => $quantity]);
                }
            }

            app(BattleManager::class)->notify($battleLog);

            if ($fleets->contains($strongest)) {
                $this->fairnessManager->claim($battleLog);
            }
        }

        foreach ($defenders->where('type', Movement::TYPE_ESCORT)->where('user_id', '!=', $target->user_id) as $escort) {
            $this->message($escort->user, 'message_escort', [
                'user' => $target->user->username,
                'losses' => $defenderLosses[$escort->id]->sum(),
                'total' => $escort->units->sum('pivot.quantity'),
            ]);
        }
    }

    public function total($fleets, $losses)
    {
        $total = [];

        foreach ($fleets as $fleet) {
            foreach ($fleet->units as $unit) {
                $total[$unit->id]['quantity'] = ($total[$unit->id]['quantity'] ?? 0) + $unit->pivot->quantity;
                $total[$unit->id]['losses'] = ($total[$unit->id]['losses'] ?? 0) + $losses[$fleet->id][$unit->id];
            }
        }

        return $total;
    }

    /**
     * @return bool is there anybody left?
     */
    public function applyLosses(Movement $fleet, $losses)
    {
        foreach ($fleet->units as $unit) {
            $quantity = $unit->pivot->quantity - $losses[$unit->id];

            $quantity > 0
                ? $fleet->units()->updateExistingPivot($unit->id, ['quantity' => $quantity])
                : $fleet->units()->detach($unit->id);
        }

        return $fleet->load('units')->units->isNotEmpty();
    }

    /**
     * May the player protect the convoy? Mercenaries need a contract.
     *
     * @return bool
     */
    public function canEscort(User $user, Movement $movement)
    {
        return config('game.convoy.is_enabled') && $movement->isConvoy()
            && ($this->isFriend($user, $movement->user) || app(ContractManager::class)->escortOf($movement));
    }

    /**
     * Send the escorts home if their convoy has arrived.
     */
    public function release(Movement $movement)
    {
        $escorts = Movement::with('user', 'units')
            ->where('target_id', $movement->id)
            ->where('type', Movement::TYPE_ESCORT)
            ->where('is_joined', true)
            ->lockForUpdate()
            ->get();

        app(ContractManager::class)->settleEscort($movement, $escorts);

        foreach ($escorts as $escort) {
            [$escort->end_x, $escort->end_y] = $movement->destination();
            $this->sendHome($escort);
            $escort->delete();
            event(new UserUpdated($escort->user_id));
        }
    }

    /**
     * Fly back from the current position to the planet.
     */
    public function sendHome(Movement $fleet, array $resources = [])
    {
        if ($fleet->units->isEmpty()) {
            return;
        }

        if ($fleet->is_joined && $target = Movement::find($fleet->target_id)) {
            [$x, $y] = $target->position();
        } else {
            [$x, $y] = $fleet->destination();
        }

        $this->technologyManager->tune($fleet->user, $fleet->units, movement: $fleet);

        $distance = hypot($fleet->end->x - $x, $fleet->end->y - $y);
        $seconds = max(1, (int) round($distance * $this->secondsPerPixel() / max(0.01, $fleet->units->min('speed'))));

        $return = Movement::create([
            'start_id' => $fleet->start_id,
            'end_id' => $fleet->end_id,
            'user_id' => $fleet->user_id,
            'type' => Movement::TYPE_SUPPORT,
            'start_x' => $x,
            'start_y' => $y,
            'ended_at' => Carbon::now()->addSeconds($seconds),
        ]);

        foreach ($fleet->units as $unit) {
            $return->units()->attach($unit->id, ['quantity' => $unit->pivot->quantity]);
        }

        foreach ($resources as $resourceId => $quantity) {
            $return->resources()->attach($resourceId, ['quantity' => $quantity]);
        }

        app(CommanderManager::class)->follow($fleet, $return);
        app(MovementManager::class)->launch($return);
    }

    protected function message(User $user, $type, array $values)
    {
        if ($user->is_bot) {
            return;
        }

        $message = Message::create(['recipient_id' => $user->id, 'message' => trans("messages.fleet.{$type}", $values)]);

        $user->notify(new MessageSended($message->id, false));
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['fleet' => trans("messages.fleet.{$message}")]);
    }
}
