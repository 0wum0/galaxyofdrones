<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Moon;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Starmap\Generator;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The debris of a big battle can form a moon. The owner can build on it, but
 * everybody else can take it away.
 */
class MoonManager
{
    const MAX_LEVEL = 5;

    /**
     * There are four different pictures.
     */
    const TYPES = 4;

    /**
     * The effect of each level: percent for the planets, or the range.
     */
    const BUILDINGS = [
        Moon::MINE => 2,
        Moon::REACTOR => 2,
        Moon::RADAR => 500,
        Moon::FORTRESS => 80,
    ];

    /**
     * Every level multiplies the strength of the own guns.
     */
    const GROWTH = 1.8;

    /**
     * The distance to the middle of the planet, the bigger ones need more.
     */
    const DISTANCE = 46;

    public function __construct(
        protected FleetManager $fleetManager,
        protected FairnessManager $fairnessManager,
        protected SiegeManager $siegeManager,
        protected TechnologyManager $technologyManager
    ) {
    }

    /**
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.moon.is_enabled');
    }

    /**
     * Get the moons of the galaxy.
     */
    public function moons()
    {
        $query = Moon::with('planet', 'user.alliance');

        return $this->isEnabled() ? $query : $query->whereRaw('1 = 0');
    }

    /**
     * Get the factor of everything the moons do. An eclipse makes it bigger.
     *
     * @return float
     */
    public function power()
    {
        return app(EventManager::class)->factor(EventManager::ECLIPSE);
    }

    /**
     * Get the bonus of all moons of the player, for example 0.1.
     *
     * @return float
     */
    public function bonus(?User $user, $building)
    {
        return $user && $this->isEnabled()
            ? Moon::where('user_id', $user->id)->sum($building) * static::BUILDINGS[$building] / 100 * $this->power()
            : 0;
    }

    /**
     * Add the bonus of the moons to the values of a planet.
     *
     * @return array
     */
    public function apply(Planet $planet, array $attributes)
    {
        foreach (['mining_rate' => Moon::MINE, 'production_rate' => Moon::REACTOR] as $name => $building) {
            if (! empty($attributes[$name]) && $bonus = $this->bonus($planet->user, $building)) {
                $attributes[$name] = (int) round($attributes[$name] * (1 + $bonus));
            }
        }

        return $attributes;
    }

    /**
     * Get the moons which work as a sensor.
     *
     * @return Collection the moons with their range
     */
    public function radars(User $user)
    {
        return $this->isEnabled()
            ? Moon::where('user_id', $user->id)->where('radar', '>', 0)->get()->map(fn (Moon $moon) => [
                'id' => "moon-{$moon->id}",
                'x' => $moon->x,
                'y' => $moon->y,
                'range' => (int) round($moon->radar * static::BUILDINGS[Moon::RADAR] * $this->power()),
            ])->toBase()
            : new Collection();
    }

    /**
     * Get the strength of the own guns.
     *
     * @return int
     */
    public function defense(Moon $moon)
    {
        return $moon->user_id ? (int) round(config('game.moon.defense') * static::GROWTH ** $moon->fortress * $this->power()) : 0;
    }

    /**
     * Get the energy and the seconds for the level.
     *
     * @return int[]
     */
    public function cost($level)
    {
        return [
            'energy' => (int) max(1, round(4000 * 2 ** ($level - 1) * config('game.moon.cost_factor'))),
            'time' => (int) max(1, round(1800 * 2 ** ($level - 1) / config('app.speed'))),
        ];
    }

    /**
     * Get the fleets of a moon, on the way or as guards.
     *
     * @return Collection
     */
    public function fleets(Moon $moon, $isJoined = null)
    {
        return Movement::with('user', 'units')
            ->where('moon_id', $moon->id)
            ->where('type', Movement::TYPE_MOON)
            ->when($isJoined !== null, fn ($query) => $query->where('is_joined', $isJoined))
            ->orderBy('ended_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Is a fleet on the way to take the moon from the user or a friend?
     *
     * @return bool
     */
    public function isThreat(User $user, Movement $movement)
    {
        return $movement->type == Movement::TYPE_MOON
            && $this->fleetManager->isFriend($user, $movement->moon?->user)
            && ! $this->fleetManager->isFriend($movement->user, $movement->moon->user);
    }

    /**
     * What can the user do with the moon?
     *
     * @return array the action (land, guard, attack or null) and the reason if it is impossible
     */
    public function action(User $user, Moon $moon)
    {
        if ($moon->user_id && $this->fleetManager->isFriend($user, $moon->user)) {
            return ['guard', null];
        }

        if ($moon->user_id && $moon->protected_until?->isFuture()) {
            return [null, 'protected'];
        }

        if ($moon->user_id && $this->fairnessManager->isNewcomer($user)) {
            return [null, 'newcomer_own'];
        }

        if ($moon->user_id && app(CouncilManager::class)->isTruce($moon->x, $moon->y)) {
            return [null, 'truce'];
        }

        if ($moon->user_id && $reason = $this->fairnessManager->blockReason($user, $moon->user)) {
            return [null, $reason];
        }

        if ($this->isFull($user)) {
            return [null, 'full'];
        }

        return [$moon->user_id ? 'attack' : 'land', null];
    }

    protected function isFull(User $user)
    {
        return Moon::where('user_id', $user->id)->count() >= config('game.moon.max_per_player');
    }

    /**
     * Send ships to the moon.
     *
     * @return Movement
     */
    public function send(User $user, $moonId, $planetId, Collection $quantities)
    {
        return DB::transaction(function () use ($user, $moonId, $planetId, $quantities) {
            $moon = $this->moons()->whereKey($moonId)->lockForUpdate()->first() ?: $this->fail('gone');
            [$action, $reason] = $this->action($user, $moon);

            if (! $action) {
                $this->fail("reason_{$reason}");
            }

            $movement = $this->siegeManager->depart($user, $moon, $planetId, $quantities, ['type' => Movement::TYPE_MOON, 'moon_id' => $moon->id]);

            if ($action === 'attack') {
                $this->warn($user, $moon, $movement->ended_at);
            }

            $this->refresh($moon->user);

            return $movement;
        });
    }

    protected function warn(User $user, Moon $moon, Carbon $endedAt)
    {
        $values = [
            'name' => $moon->name,
            'user' => $user->username,
            'time' => $endedAt->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
        ];

        $this->tell($moon->user, 'warning', $values);

        app(VoiceManager::class)->say($moon->user, VoiceManager::ATTACK, 'moon');
        app(DiscordManager::class)->notify(
            $moon->user, 'attack', trans('messages.moon.warning_title', $values), trans('messages.moon.message_warning', $values)
        );
    }

    /**
     * A fleet has reached the moon.
     *
     * @return bool is the movement over?
     */
    public function arrive(Movement $movement)
    {
        $moon = $this->moons()->whereKey($movement->moon_id)->lockForUpdate()->first();
        $action = $moon && ! $movement->is_joined ? $this->action($movement->user, $moon)[0] : null;

        if ($action === 'attack') {
            return $this->battle($movement, $moon);
        }

        if (! $action) {
            if (! $movement->is_joined) {
                $this->tell($movement->user, 'canceled');
            }

            $this->fleetManager->sendHome($movement);

            return true;
        }

        $this->join($movement, $moon);

        if ($action === 'land') {
            $this->take($moon, $movement->user);
            $this->tell($movement->user, 'landed', ['name' => $moon->name]);
        }

        $this->refresh($moon->user);

        return false;
    }

    /**
     * The fleet stays on the moon.
     */
    protected function join(Movement $movement, Moon $moon)
    {
        $movement->update(['is_joined' => true, 'ended_at' => Carbon::now()->addYears(SiegeManager::GUARD_YEARS)]);
        event(new UserUpdated($movement->user_id));
    }

    /**
     * Give the moon to a new owner.
     */
    protected function take(Moon $moon, ?User $user, array $values = [])
    {
        $former = $moon->user;

        $moon->update($values + [
            'user_id' => $user?->id,
            'building' => null,
            'ended_at' => null,
            'protected_until' => $user ? Carbon::now()->addSeconds(config('game.moon.protection')) : null,
        ]);
        $moon->setRelation('user', $user);

        // The bonus works on all planets of the owner.
        foreach (array_filter([$former, $user]) as $owner) {
            $this->technologyManager->sync($owner->id);
        }
    }

    /**
     * The fleet fights against the guards and the guns. The winner stays.
     *
     * @return bool is the movement over?
     */
    protected function battle(Movement $movement, Moon $moon)
    {
        $guards = $this->fleets($moon, true);
        $owner = $moon->user;

        $attack = $this->fleetManager->strength($movement, 'attack');
        $defense = $this->defense($moon) + $guards->sum(fn (Movement $fleet) => $this->fleetManager->strength($fleet, 'defense'));
        $ratio = $attack / max(1, $defense);
        $isWon = $ratio >= 1;

        $attackerLosses = $this->fleetManager->losses($movement, $isWon ? $ratio ** -1.5 : 1);
        $guardLosses = $guards->mapWithKeys(
            fn (Movement $fleet) => [$fleet->id => $this->fleetManager->losses($fleet, $isWon ? 1 : $ratio ** 1.5)]
        );

        $this->fleetManager->command(collect([$movement]), $guards, $ratio, $isWon);
        $this->report($movement, $attackerLosses, $guards, $guardLosses, $moon, $isWon);

        app(DiscoveryManager::class)->debris(
            $this->fleetManager->lostValue($movement, collect([$movement->id => $attackerLosses]))
                + $guards->sum(fn (Movement $fleet) => $this->fleetManager->lostValue($fleet, $guardLosses)),
            $moon->x, $moon->y
        );

        foreach ($guards as $fleet) {
            if (! $this->fleetManager->applyLosses($fleet, $guardLosses[$fleet->id])) {
                $fleet->delete();
            } elseif ($isWon) {
                // A repair ship can save some drones, but they have to leave.
                $this->fleetManager->sendHome($fleet);
                $fleet->delete();
            }
        }

        $survives = $this->fleetManager->applyLosses($movement, $attackerLosses);
        $values = ['name' => $moon->name, 'user' => $movement->user->username];

        if (! $isWon) {
            $this->fleetManager->sendHome($movement);
            $this->tell($owner, 'won', $values);
            $this->refresh($owner);

            return true;
        }

        // The fight also damages the buildings.
        $this->take($moon, $movement->user, collect(static::BUILDINGS)->map(fn ($value, $building) => max(0, $moon->{$building} - 1))->all());
        $this->tell($owner, 'lost', $values);
        $this->tell($movement->user, 'taken', $values);

        if ($survives) {
            $this->join($movement, $moon);
        }

        $this->refresh($owner);
        $this->refresh($movement->user);

        return ! $survives;
    }

    protected function report(Movement $movement, $attackerLosses, Collection $guards, $guardLosses, Moon $moon, $isWon)
    {
        $battleLog = BattleLog::create([
            'attacker_id' => $movement->user_id,
            'defender_id' => $moon->user_id,
            'start_id' => $movement->start_id,
            'end_id' => $moon->planet_id,
            'start_name' => $movement->start->display_name,
            'end_name' => $moon->name,
            'type' => BattleLog::TYPE_MOON,
            'winner' => $isWon ? BattleLog::WINNER_ATTACKER : BattleLog::WINNER_DEFENDER,
        ]);

        foreach ([
            BattleLog::OWNER_ATTACKER => $this->fleetManager->total([$movement], [$movement->id => $attackerLosses]),
            BattleLog::OWNER_DEFENDER => $this->fleetManager->total($guards, $guardLosses),
        ] as $owner => $units) {
            foreach ($units as $unitId => $values) {
                $battleLog->units()->attach($unitId, ['owner' => $owner] + $values);
            }
        }

        app(BattleManager::class)->notify($battleLog);
    }

    /**
     * Build the next level.
     */
    public function build(User $user, $moonId, $building)
    {
        DB::transaction(function () use ($user, $moonId, $building) {
            $moon = $this->own($user, $moonId);
            $user = User::whereKey($user->id)->lockForUpdate()->first();

            if ($moon->building) {
                $this->fail('busy');
            }

            if ($moon->{$building} >= static::MAX_LEVEL) {
                $this->fail('done');
            }

            $cost = $this->cost($moon->{$building} + 1);

            if (! $user->hasEnergy($cost['energy'])) {
                $this->fail('energy');
            }

            $user->decrementEnergy($cost['energy']);
            $moon->update(['building' => $building, 'ended_at' => Carbon::now()->addSeconds($cost['time'])]);

            event(new UserUpdated($user->id));
        });
    }

    /**
     * The construction is over.
     */
    public function finish(Moon $moon)
    {
        $building = $moon->building;
        $moon->update([
            'building' => null,
            'ended_at' => null,
        ] + ($building ? [$building => min(static::MAX_LEVEL, $moon->{$building} + 1)] : []));

        if (! $moon->user_id) {
            return;
        }

        if (in_array($building, [Moon::MINE, Moon::REACTOR])) {
            $this->technologyManager->sync($moon->user_id);
        }

        event(new UserUpdated($moon->user_id));
    }

    /**
     * Give the moon away, so there is a place for a better one.
     */
    public function leave(User $user, $moonId)
    {
        DB::transaction(function () use ($user, $moonId) {
            $moon = $this->own($user, $moonId);

            $this->fleets($moon, true)->each(fn (Movement $fleet) => $this->sendHome($fleet));
            $this->take($moon, null);
        });
    }

    /**
     * Call the own guards back.
     */
    public function recall(User $user, $moonId)
    {
        DB::transaction(fn () => Movement::with('user', 'units')
            ->where('user_id', $user->id)
            ->where('moon_id', $moonId)
            ->where('type', Movement::TYPE_MOON)
            ->where('is_joined', true)
            ->lockForUpdate()
            ->get()
            ->each(fn (Movement $fleet) => $this->sendHome($fleet)));
    }

    protected function sendHome(Movement $fleet)
    {
        $this->fleetManager->sendHome($fleet);
        $fleet->delete();
        event(new UserUpdated($fleet->user_id));
    }

    protected function own(User $user, $moonId)
    {
        return $this->moons()->whereKey($moonId)->where('user_id', $user->id)->lockForUpdate()->first() ?: $this->fail('gone');
    }

    /**
     * Send the guards of former friends home. It is called by the cronjob.
     */
    public function run()
    {
        Movement::with('user', 'units', 'moon.user')->where('type', Movement::TYPE_MOON)->where('is_joined', true)->get()
            ->reject(fn (Movement $fleet) => $this->isEnabled() && $this->fleetManager->isFriend($fleet->user, $fleet->moon?->user))
            ->each(fn (Movement $fleet) => DB::transaction(fn () => $this->sendHome($fleet)));
    }

    /**
     * The debris of a big battle can form a moon. It belongs to the owner of
     * the planet, otherwise everybody can land there.
     *
     * @param int $value the energy of the destroyed ships
     *
     * @return Moon|null
     */
    public function form(BattleLog $battleLog, $value)
    {
        $planet = Planet::find($battleLog->end_id);

        if (! $this->isEnabled() || ! $planet || mt_rand(1, 10000) > $this->chance($value) * 100
            || Moon::where('planet_id', $planet->id)->exists()) {
            return null;
        }

        $owner = $planet->user && ! $this->isFull($planet->user) ? $planet->user : null;
        $angle = $planet->id * 2.4;
        $distance = static::DISTANCE + 8 * $planet->size;
        $place = fn ($value) => (int) min(Generator::SIZE - 1, max(0, round($value)));

        $moon = Moon::create([
            'planet_id' => $planet->id,
            'user_id' => $owner?->id,
            'type' => mt_rand(0, static::TYPES - 1),
            'x' => $place($planet->x + cos($angle) * $distance),
            'y' => $place($planet->y + sin($angle) * $distance),
            'protected_until' => $owner ? Carbon::now()->addSeconds(config('game.moon.protection')) : null,
        ]);

        app(NewsManager::class)->moon($moon);

        foreach (array_filter([$battleLog->attacker, $battleLog->defender]) as $user) {
            $this->tell($user, 'formed', ['name' => $moon->name, 'owner' => $owner?->username ?? trans('messages.moon.free')]);
        }

        return $moon;
    }

    /**
     * Get the chance for a moon in percent.
     *
     * @return float
     */
    public function chance($value)
    {
        return min(100, min(config('game.moon.max_chance'), $value / max(1, config('game.moon.chance_value'))) * $this->power());
    }

    protected function refresh(?User $user)
    {
        if ($user) {
            event(new UserUpdated($user->id));
        }
    }

    protected function tell(User $user, $key, array $values = [])
    {
        if (! $user->is_bot) {
            $message = Message::create(['recipient_id' => $user->id, 'message' => trans("messages.moon.message_{$key}", $values)]);

            $user->notify(new MessageSended($message->id, false));
        }
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['discovery' => trans("messages.moon.{$message}")]);
    }
}
