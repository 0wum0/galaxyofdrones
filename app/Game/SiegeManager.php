<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\BattleLog;
use App\Models\Megastructure;
use App\Models\Message;
use App\Models\Moon;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Starmap\Generator;
use App\Support\Bounds;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The megastructures stand in the open space. Other alliances can attack them,
 * so the members have to guard them.
 */
class SiegeManager
{
    /**
     * Every level multiplies the strength of the own guns.
     */
    const GROWTH = 1.8;

    /**
     * The structure repairs itself, percent per hour.
     */
    const REPAIR = 2;

    /**
     * The guards stay until somebody calls them back.
     */
    const GUARD_YEARS = 5;

    public function __construct(
        protected FleetManager $fleetManager,
        protected FairnessManager $fairnessManager,
        protected StorageManager $storageManager,
        protected TechnologyManager $technologyManager,
        protected MegastructureManager $megastructureManager
    ) {
    }

    /**
     * Only finished megastructures can be found in space.
     *
     * @return bool
     */
    public function isEnabled()
    {
        return $this->megastructureManager->isEnabled() && config('game.megastructure.has_sieges');
    }

    /**
     * Get the megastructures which stand in space.
     */
    public function structures()
    {
        $query = Megastructure::with('alliance')->where('level', '>', 0)->whereNotNull('x');

        return $this->isEnabled() ? $query : $query->whereRaw('1 = 0');
    }

    /**
     * Get the strength of the own guns.
     *
     * @return int
     */
    public function defense(Megastructure $structure)
    {
        return (int) round(config('game.megastructure.defense') * static::GROWTH ** ($structure->level - 1));
    }

    /**
     * Get the fleets which guard the megastructure.
     *
     * @return Collection
     */
    public function guards(Megastructure $structure, $isJoined = true)
    {
        return Movement::with('user', 'units')
            ->where('megastructure_id', $structure->id)
            ->where('type', Movement::TYPE_GUARD)
            ->when($isJoined, fn ($query) => $query->where('is_joined', true))
            ->orderBy('id')
            ->get();
    }

    /**
     * Get the fleets which are on the way to attack the megastructure.
     *
     * @return Collection
     */
    public function sieges(Megastructure $structure)
    {
        return Movement::with('user', 'units')
            ->where('megastructure_id', $structure->id)
            ->where('type', Movement::TYPE_SIEGE)
            ->orderBy('ended_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Is there a siege on the way?
     *
     * @return bool
     */
    public function isThreat(User $user, Movement $movement)
    {
        return $movement->type == Movement::TYPE_SIEGE
            && $user->alliance_id
            && $movement->megastructure?->alliance_id == $user->alliance_id;
    }

    /**
     * What can the user do with the megastructure?
     *
     * @return array the action (guard, siege or null) and the reason if it is impossible
     */
    public function action(User $user, Megastructure $structure)
    {
        if ($user->alliance_id == $structure->alliance_id) {
            return ['guard', null];
        }

        if ($structure->protected_until?->isFuture()) {
            return [null, 'protected'];
        }

        if ($this->fairnessManager->isNewcomer($user)) {
            return [null, 'newcomer_own'];
        }

        if (app(CouncilManager::class)->isTruce($structure->x, $structure->y)) {
            return [null, 'truce'];
        }

        $reason = $this->fairnessManager->blockReason($user, $this->strongest($structure));

        return $reason ? [null, $reason] : ['siege', null];
    }

    /**
     * The best player speaks for the alliance, but nobody on vacation while
     * others are there.
     *
     * @return User|null
     */
    protected function strongest(Megastructure $structure)
    {
        return $structure->alliance->members()->orderByDesc('experience')->orderBy('id')->get()
            ->sortBy(fn (User $member) => $member->isOnVacation())
            ->first();
    }

    /**
     * Get the planets of the user with their combat ships.
     *
     * @param Megastructure|Moon $structure
     */
    public function hangars(User $user, $structure)
    {
        $user->loadMissing('units');

        return $user->planets()->with('populations.unit')->get()->map(fn (Planet $planet) => [
            'id' => $planet->id,
            'name' => $planet->display_name,
            'resource_id' => $planet->resource_id,
            'units' => $this->storageManager->hangar($planet, $user, FleetManager::COMBAT_TYPES)->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'name' => $unit->translation('name'),
                'quantity' => (int) $unit->available,
                'attack' => (int) $unit->attack,
                'defense' => (int) $unit->defense,
                'capacity' => 0,
                'seconds' => $this->seconds($planet, $structure, $unit->speed),
            ])->values(),
        ])
            ->filter(fn ($planet) => $planet['units']->isNotEmpty())
            ->sortBy(fn ($planet) => $planet['units']->min('seconds'))
            ->values();
    }

    protected function seconds(Planet $planet, $structure, $speed)
    {
        $distance = hypot($planet->x - $structure->x, $planet->y - $structure->y);

        return max(1, (int) round($distance / Planet::AU_PER_PIXEL * config('game.movement.time_offset') / max(0.01, $speed)));
    }

    /**
     * Send ships to guard or to attack the megastructure.
     *
     * @return Movement
     */
    public function send(User $user, $structureId, $planetId, Collection $quantities)
    {
        return DB::transaction(function () use ($user, $structureId, $planetId, $quantities) {
            $structure = $this->structures()->whereKey($structureId)->lockForUpdate()->first() ?: $this->fail('gone');
            [$action, $reason] = $this->action($user, $structure);

            if (! $action) {
                $this->fail("reason_{$reason}");
            }

            $partners = $action === 'siege' ? $this->partners($user, $structure) : collect();

            $movement = $this->depart($user, $structure, $planetId, $quantities, [
                'type' => $action === 'siege' ? Movement::TYPE_SIEGE : Movement::TYPE_GUARD,
                'megastructure_id' => $structure->id,
            ], $partners);
            $endedAt = $movement->ended_at;

            // The fleets of an alliance wait for each other and strike together.
            foreach ($partners as $partner) {
                $partner->update(['ended_at' => $endedAt]);
                event(new UserUpdated($partner->user_id));
            }

            if ($action === 'siege' && $partners->isEmpty()) {
                $this->warn($user, $structure, $endedAt);
            }

            $this->refresh($structure->alliance);

            return $movement;
        });
    }

    /**
     * Take the ships of the planet and send them to a place in space.
     *
     * @param Megastructure|Moon $place
     * @param array              $values   the values of the movement
     * @param Collection|null    $partners the fleet waits for these ones
     *
     * @return Movement
     */
    public function depart(User $user, $place, $planetId, Collection $quantities, array $values, ?Collection $partners = null)
    {
        $planet = $user->planets()->whereKey($planetId)->first() ?: $this->fail('no_ships');
        $planet->setRelation('user', $user);
        $units = Unit::findAllByIds($quantities->keys());

        if ($units->isEmpty() || $units->count() != $quantities->count()) {
            $this->fail('no_ships');
        }

        foreach ($units as $unit) {
            if (! in_array($unit->type, FleetManager::COMBAT_TYPES)
                || ! $this->storageManager->hasPopulation($planet, $unit, $quantities->get($unit->id))) {
                $this->fail('no_ships');
            }
        }

        $this->technologyManager->tune($user, $units);

        $movement = Movement::create($values + [
            'start_id' => $planet->id,
            'end_id' => $planet->id,
            'user_id' => $user->id,
            'end_x' => $place->x,
            'end_y' => $place->y,
            'ended_at' => ($partners ?? collect())->pluck('ended_at')
                ->push(Carbon::now()->addSeconds($this->seconds($planet, $place, $units->min('speed'))))
                ->max()->copy(),
        ]);

        foreach ($units as $unit) {
            $this->storageManager->decrementPopulation($planet, $unit, $quantities->get($unit->id));
            $movement->units()->attach($unit->id, ['quantity' => $quantities->get($unit->id)]);
        }

        app(MovementManager::class)->launch($movement);

        return $movement;
    }

    protected function partners(User $user, Megastructure $structure)
    {
        return $this->sieges($structure)->filter(fn (Movement $movement) => $movement->remaining > 0
            && ($movement->user_id == $user->id || $user->isAlliedWith($movement->user)));
    }

    /**
     * Tell the alliance about the attack.
     */
    protected function warn(User $user, Megastructure $structure, Carbon $endedAt)
    {
        $values = [
            'name' => $structure->name,
            'user' => $user->username,
            'time' => $endedAt->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
        ];

        $this->log($structure->alliance, 'siege', $structure);

        foreach ($structure->alliance->members as $member) {
            $this->tell($member, trans('messages.siege.message_warning', $values));

            app(VoiceManager::class)->say($member, VoiceManager::ATTACK, 'siege');
            app(DiscordManager::class)->notify(
                $member, 'attack', trans('messages.siege.warning_title', $values), trans('messages.siege.message_warning', $values)
            );
        }
    }

    /**
     * A fleet has reached the megastructure.
     *
     * @return bool is the movement over?
     */
    public function arrive(Movement $movement)
    {
        $structure = $this->structures()->whereKey($movement->megastructure_id)->lockForUpdate()->first();
        $action = $structure ? $this->action($movement->user, $structure)[0] : null;

        if ($movement->type == Movement::TYPE_GUARD) {
            if ($action !== 'guard' || $movement->is_joined) {
                $this->fleetManager->sendHome($movement);

                return true;
            }

            $movement->update(['is_joined' => true, 'ended_at' => Carbon::now()->addYears(static::GUARD_YEARS)]);
            $this->refresh($structure->alliance);

            return false;
        }

        if ($action !== 'siege') {
            $this->tell($movement->user, trans('messages.siege.message_canceled'));
            $this->fleetManager->sendHome($movement);

            return true;
        }

        $this->battle($movement, $structure);

        return true;
    }

    /**
     * All fleets of the attackers fight against the guards and the guns.
     */
    protected function battle(Movement $movement, Megastructure $structure)
    {
        $attackers = $this->sieges($structure)
            ->filter(fn (Movement $other) => $other->id == $movement->id
                || ($other->ended_at <= $movement->ended_at && $this->fleetManager->isFriend($movement->user, $other->user)))
            ->values();
        $guards = $this->guards($structure);

        $attack = $attackers->sum(fn (Movement $fleet) => $this->fleetManager->strength($fleet, 'attack'));
        $defense = $this->defense($structure) + $guards->sum(fn (Movement $fleet) => $this->fleetManager->strength($fleet, 'defense'));
        $ratio = $attack / max(1, $defense);
        $isWon = $ratio >= 1;

        $losses = fn ($fleets, $rate) => $fleets->mapWithKeys(fn (Movement $fleet) => [$fleet->id => $this->fleetManager->losses($fleet, $rate)]);
        $attackerLosses = $losses($attackers, $isWon ? $ratio ** -1.5 : 1);
        $guardLosses = $losses($guards, $isWon ? 1 : $ratio ** 1.5);

        $this->fleetManager->command($attackers, $guards, $ratio, $isWon);
        $this->report($attackers, $attackerLosses, $guards, $guardLosses, $structure, $isWon);

        app(DiscoveryManager::class)->debris(
            $attackers->sum(fn (Movement $fleet) => $this->fleetManager->lostValue($fleet, $attackerLosses))
                + $guards->sum(fn (Movement $fleet) => $this->fleetManager->lostValue($fleet, $guardLosses)),
            $structure->x, $structure->y
        );

        foreach ($attackers as $fleet) {
            $this->fleetManager->applyLosses($fleet, $attackerLosses[$fleet->id]);
            $this->fleetManager->sendHome($fleet);

            if (! $fleet->is($movement)) {
                $fleet->delete();
            }
        }

        foreach ($guards as $fleet) {
            if (! $this->fleetManager->applyLosses($fleet, $guardLosses[$fleet->id])) {
                $fleet->delete();
            }
        }

        $this->finish($attackers, $structure, $isWon);
    }

    /**
     * Damage the megastructure and share the loot.
     */
    protected function finish(Collection $attackers, Megastructure $structure, $isWon)
    {
        $level = $structure->level;
        $loot = 0;

        if ($isWon) {
            $loot = (int) floor($this->megastructureManager->cost($structure->type, $level)['energy'] * config('game.megastructure.loot_share') / 100);
            $health = $structure->current_health - config('game.megastructure.siege_damage');

            $structure->update([
                'level' => $health > 0 ? $level : $level - 1,
                'health' => $health > 0 ? $health : 100,
                'damaged_at' => $health > 0 ? Carbon::now() : null,
                'protected_until' => Carbon::now()->addSeconds(config('game.megastructure.protection')),
            ]);
        }

        $isLost = $structure->level < $level;
        $alliance = $structure->alliance;
        $values = ['name' => $structure->name, 'level' => $structure->level, 'health' => $structure->current_health];
        $result = ! $isWon ? 'won' : ($isLost ? 'lost' : 'damaged');

        $this->log($alliance, "siege_{$result}", $structure);

        foreach ($alliance->members as $member) {
            $this->tell($member, trans("messages.siege.message_{$result}", $values));
        }

        $total = max(1, $attackers->sum(fn (Movement $fleet) => $this->fleetManager->strength($fleet, 'attack')));

        foreach ($attackers->groupBy('user_id') as $fleets) {
            $user = User::whereKey($fleets->first()->user_id)->lockForUpdate()->first();
            $energy = (int) floor($loot * $fleets->sum(fn (Movement $fleet) => $this->fleetManager->strength($fleet, 'attack')) / $total);

            if ($energy) {
                $user->incrementEnergy($energy);
                $this->tell($user, trans('messages.siege.message_loot', ['energy' => $energy] + $values));
            }

            event(new UserUpdated($user->id));
        }

        if ($isLost) {
            app(NewsManager::class)->siege($attackers->first()->user, $alliance, $structure);

            if ($structure->type === Megastructure::DYSON) {
                $this->megastructureManager->syncAlliance($alliance);
            }
        }

        $this->refresh($alliance);
    }

    /**
     * The leader gets the report for the alliance, every attacker an own one.
     */
    protected function report(Collection $attackers, $attackerLosses, Collection $guards, $guardLosses, Megastructure $structure, $isWon)
    {
        $lost = $this->fleetManager->total($guards, $guardLosses);
        $leader = $structure->alliance->members()->orderByDesc('alliance_role')->orderBy('id')->first();

        foreach ($attackers->groupBy('user_id') as $fleets) {
            $fleet = $fleets->first();

            $battleLog = BattleLog::create([
                'attacker_id' => $fleet->user_id,
                'defender_id' => $leader->id,
                'start_id' => $fleet->start_id,
                'end_id' => $leader->capital_id ?: $fleet->start_id,
                'start_name' => $fleet->start->display_name,
                'end_name' => "{$structure->name} [{$structure->alliance->tag}]",
                'type' => BattleLog::TYPE_SIEGE,
                'winner' => $isWon ? BattleLog::WINNER_ATTACKER : BattleLog::WINNER_DEFENDER,
            ]);

            foreach ([
                BattleLog::OWNER_ATTACKER => $this->fleetManager->total($fleets, $attackerLosses),
                BattleLog::OWNER_DEFENDER => $lost,
            ] as $owner => $units) {
                foreach ($units as $unitId => $values) {
                    $battleLog->units()->attach($unitId, ['owner' => $owner] + $values);
                }
            }

            app(BattleManager::class)->notify($battleLog);
        }
    }

    /**
     * Call the own guards back.
     */
    public function recall(User $user, $structureId)
    {
        DB::transaction(function () use ($user, $structureId) {
            $guards = Movement::with('user', 'units')
                ->where('user_id', $user->id)
                ->where('megastructure_id', $structureId)
                ->where('type', Movement::TYPE_GUARD)
                ->where('is_joined', true)
                ->lockForUpdate()
                ->get();

            foreach ($guards as $guard) {
                $this->fleetManager->sendHome($guard);
                $guard->delete();
            }

            event(new UserUpdated($user->id));
        });
    }

    /**
     * Give the new megastructures a place and send the guards of former members
     * home. It is called by the cronjob.
     */
    public function run()
    {
        Megastructure::with('alliance')->where('level', '>', 0)->whereNull('x')->get()->each(fn ($structure) => $this->place($structure));

        $guards = Movement::with('user')->where('type', Movement::TYPE_GUARD)->where('is_joined', true)->get();

        foreach ($guards->groupBy('megastructure_id') as $id => $fleets) {
            $structure = $this->structures()->whereKey($id)->first();

            $fleets->reject(fn (Movement $fleet) => $structure && $fleet->user->alliance_id == $structure->alliance_id)
                ->unique('user_id')
                ->each(fn (Movement $fleet) => $this->recall($fleet->user, $id));
        }
    }

    /**
     * Find a free place near the home of the leader.
     */
    public function place(Megastructure $structure)
    {
        $home = $structure->alliance?->members()->with('capital')->orderByDesc('alliance_role')->orderBy('id')->get()
            ->firstWhere(fn (User $user) => $user->capital)?->capital;

        if (! $home) {
            return;
        }

        for ($i = 0; $i < 60; $i++) {
            $angle = mt_rand(0, 359) * M_PI / 180;
            $distance = mt_rand(300, 700 + 20 * $i);
            $x = (int) round(min(Generator::SIZE - 100, max(100, $home->x + cos($angle) * $distance)));
            $y = (int) round(min(Generator::SIZE - 100, max(100, $home->y + sin($angle) * $distance)));
            $bounds = fn ($range) => [[$x - $range, $x + $range], [$y - $range, $y + $range]];
            [$rangeX, $rangeY] = $bounds(250);

            $isFree = ! Planet::inBounds(new Bounds($x - 80, $y - 80, $x + 80, $y + 80))->exists()
                && ! Megastructure::whereBetween('x', $rangeX)->whereBetween('y', $rangeY)->exists();

            if ($isFree || $i === 59) {
                $structure->update([
                    'x' => $x,
                    'y' => $y,
                    'protected_until' => Carbon::now()->addSeconds(config('game.megastructure.protection')),
                ]);

                return;
            }
        }
    }

    protected function log(Alliance $alliance, $event, Megastructure $structure)
    {
        $alliance->messages()->create(['event' => $event, 'message' => $structure->name]);
    }

    protected function refresh(Alliance $alliance)
    {
        foreach ($alliance->members()->where('is_bot', false)->pluck('id') as $id) {
            event(new UserUpdated($id));
        }
    }

    protected function tell(User $user, $text)
    {
        if (! $user->is_bot) {
            $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

            $user->notify(new MessageSended($message->id, false));
        }
    }

    protected function fail($message)
    {
        throw ValidationException::withMessages(['discovery' => trans("messages.siege.{$message}")]);
    }
}
