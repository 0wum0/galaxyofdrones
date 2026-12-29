<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\AllianceTransfer;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Shield;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The members of an alliance protect each other. Their fleets stay at the
 * planet of the ally and fight there, but they still belong to their owner.
 */
class StationManager
{
    /**
     * The fleets stay until somebody calls them back.
     */
    const STATION_YEARS = 5;

    /**
     * The pause between two shields for the same planet, in seconds.
     */
    const SHIELD_PAUSE = 86400;

    public function __construct(
        protected FleetManager $fleetManager,
        protected StorageManager $storageManager,
        protected TechnologyManager $technologyManager
    ) {
    }

    /**
     * Get the fleets which protect the planet.
     *
     * @return Collection
     */
    public function guards(Planet $planet, $isJoined = true)
    {
        if (! $planet->user) {
            return collect();
        }

        // The planet can have a new owner in the meantime.
        return Movement::with('user', 'units')
            ->where('guarded_id', $planet->id)
            ->where('type', Movement::TYPE_STATION)
            ->when($isJoined, fn ($query) => $query->where('is_joined', true))
            ->orderBy('id')
            ->get()
            ->filter(fn (Movement $fleet) => $fleet->user->isCompanionOf($planet->user))
            ->values();
    }

    /**
     * Get everything for the page of the alliance.
     *
     * @return array
     */
    public function state(User $user)
    {
        return $this->overview($user, User::where('alliance_id', $user->alliance_id));
    }

    /**
     * Get the planets of the friends with their guards and the attacks on them.
     *
     * @return array
     */
    public function friends(User $user)
    {
        // Who has not joined the season has no planets there.
        return $this->overview($user, User::whereKey(app(FriendManager::class)->ids($user->id))->whereNotNull('started_at'));
    }

    protected function overview(User $user, Builder $query)
    {
        $members = $query->where('is_bot', false)->orderBy('username')->with(['planets' => fn ($query) => $query->orderBy('id')])->get();
        $planets = $members->flatMap->planets->keyBy('id');

        $fleets = Movement::with('user', 'units')
            ->where('type', Movement::TYPE_STATION)
            ->whereIn('guarded_id', $planets->keys())
            ->orderBy('ended_at')
            ->get();

        $threats = $this->threats($members->modelKeys());
        $shielded = Shield::whereIn('planet_id', $planets->keys())->where('ended_at', '>', Carbon::now())->pluck('planet_id')->flip();

        $fleet = fn (Movement $movement) => [
            'id' => $movement->id,
            'username' => $movement->user->username,
            'is_own' => $movement->user_id == $user->id,
            'is_joined' => $movement->is_joined,
            'remaining' => $movement->is_joined ? 0 : $movement->remaining,
            'planet' => $planets[$movement->guarded_id]->display_name,
            'units' => $movement->units->sortBy('sort_order')->map(fn (Unit $unit) => [
                'id' => $unit->id, 'name' => $unit->translation('name'), 'quantity' => (int) $unit->pivot->quantity,
            ])->values(),
        ];

        return [
            'is_enabled' => (bool) config('game.alliance.can_station'),
            'can_shield' => (bool) config('game.alliance.can_shield'),
            'shield_cost' => (int) config('game.shield.solarion_count'),
            'solarion' => (int) $user->solarion,
            'limit' => (int) config('game.alliance.station_limit'),
            'threats' => $threats->map(fn (Movement $movement) => [
                'id' => $movement->id,
                'attacker' => $movement->user->username,
                'attacker_alliance' => $movement->user->alliance?->tag,
                'username' => $movement->end->user->username,
                'planet_id' => $movement->end_id,
                'planet' => $movement->end->display_name,
                'is_own' => $movement->end->user_id == $user->id,
                'is_occupy' => $movement->type == Movement::TYPE_OCCUPY,
                'remaining' => $movement->remaining,
            ]),
            'members' => $members->map(fn (User $member) => [
                'username' => $member->username,
                'avatar' => $member->avatar(),
                'is_own' => $member->id == $user->id,
                'planets' => $member->planets->reject(fn (Planet $planet) => Universe::isArtifact($planet))->map(fn (Planet $planet) => [
                    'id' => $planet->id,
                    'name' => $planet->display_name,
                    'x' => $planet->x,
                    'y' => $planet->y,
                    'resource_id' => $planet->resource_id,
                    'is_capital' => $planet->id == $member->capital_id,
                    'is_shielded' => $shielded->has($planet->id),
                    'threats' => $threats->where('end_id', $planet->id)->count(),
                    'fleets' => $fleets->where('guarded_id', $planet->id)->map($fleet)->values(),
                ])->values(),
            ]),
            'own_fleets' => $fleets->where('user_id', $user->id)->map($fleet)->values(),
        ];
    }

    /**
     * Get the planet of an ally.
     *
     * @return Planet
     */
    public function planet(User $user, $id)
    {
        $planet = Planet::with('user')->whereKey($id)->first();

        abort_unless($planet && $user->isCompanionOf($planet->user) && ! Universe::isArtifact($planet), 404);

        return $planet;
    }

    /**
     * Get the own planets with their combat ships.
     */
    public function hangars(User $user, Planet $target)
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
                'defense' => (int) $unit->defense,
                'seconds' => $this->seconds($planet, $target, $unit->speed),
            ])->values(),
        ])
            ->filter(fn ($planet) => $planet['units']->isNotEmpty())
            ->sortBy(fn ($planet) => $planet['units']->min('seconds'))
            ->values();
    }

    protected function seconds(Planet $planet, Planet $target, $speed)
    {
        return max(1, (int) round($target->travelTimeTo($planet) / max(0.01, $speed)));
    }

    /**
     * Send a fleet to the planet of an ally.
     *
     * @return Movement
     */
    public function send(User $user, $targetId, $planetId, Collection $quantities)
    {
        if (! config('game.alliance.can_station')) {
            $this->fail('disabled');
        }

        return DB::transaction(function () use ($user, $targetId, $planetId, $quantities) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $target = $this->planet($user, $targetId);
            $planet = $user->planets()->whereKey($planetId)->first() ?: $this->fail('no_ships');
            $planet->setRelation('user', $user);
            $units = Unit::findAllByIds($quantities->keys());

            if ($this->guards($target, false)->count() >= config('game.alliance.station_limit')) {
                $this->fail('full');
            }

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

            // The end is the own planet, because the fleet comes back.
            $movement = Movement::create([
                'start_id' => $planet->id,
                'end_id' => $planet->id,
                'guarded_id' => $target->id,
                'user_id' => $user->id,
                'type' => Movement::TYPE_STATION,
                'end_x' => $target->x,
                'end_y' => $target->y,
                'ended_at' => Carbon::now()->addSeconds($this->seconds($planet, $target, $units->min('speed'))),
            ]);

            foreach ($units as $unit) {
                $this->storageManager->decrementPopulation($planet, $unit, $quantities->get($unit->id));
                $movement->units()->attach($unit->id, ['quantity' => $quantities->get($unit->id)]);
            }

            app(MovementManager::class)->launch($movement);
            event(new UserUpdated($target->user_id));

            return $movement;
        });
    }

    /**
     * A fleet has reached the planet of the ally.
     *
     * @return bool is the movement over?
     */
    public function arrive(Movement $movement)
    {
        $planet = Planet::with('user')->find($movement->guarded_id);

        if (! $planet || $movement->is_joined || ! config('game.alliance.can_station') || ! $movement->user->isCompanionOf($planet->user)) {
            $this->sendHome($movement);

            return true;
        }

        $movement->update(['is_joined' => true, 'ended_at' => Carbon::now()->addYears(static::STATION_YEARS)]);

        $this->tell($planet->user, trans('messages.station.message_arrived', [
            'user' => $movement->user->username, 'planet' => $planet->display_name,
        ]));

        event(new UserUpdated($planet->user_id));

        return false;
    }

    /**
     * Call a fleet back. The owner of the planet can also send it home.
     */
    public function recall(User $user, $id)
    {
        DB::transaction(function () use ($user, $id) {
            $movement = Movement::with('user', 'units', 'guarded')
                ->whereKey($id)
                ->where('type', Movement::TYPE_STATION)
                ->where('is_joined', true)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($movement->user_id == $user->id || $movement->guarded?->user_id == $user->id, 403);

            $this->end($movement);
        });
    }

    /**
     * Send the fleets home which protect somebody who is not an ally anymore.
     */
    public function run()
    {
        Movement::with('user', 'units', 'guarded.user')
            ->where('type', Movement::TYPE_STATION)
            ->where('is_joined', true)
            ->get()
            ->reject(fn (Movement $movement) => config('game.alliance.can_station') && $movement->user->isCompanionOf($movement->guarded?->user))
            ->each(fn (Movement $movement) => DB::transaction(function () use ($movement) {
                // Somebody could have called it back at the same time.
                if (Movement::whereKey($movement->id)->where('is_joined', true)->lockForUpdate()->exists()) {
                    $this->end($movement);
                }
            }));
    }

    /**
     * The alliance does not exist anymore.
     */
    public function dissolve(Alliance $alliance)
    {
        $ids = $alliance->members()->pluck('id');

        Movement::with('user', 'units', 'guarded')
            ->where('type', Movement::TYPE_STATION)
            ->where('is_joined', true)
            ->whereIn('user_id', $ids)
            ->get()
            ->each(fn (Movement $movement) => $this->end($movement));
    }

    protected function end(Movement $movement)
    {
        $planet = $movement->guarded;

        $this->sendHome($movement);
        $movement->delete();

        event(new UserUpdated($movement->user_id));

        if ($planet) {
            event(new PlanetUpdated($planet->id));
            $planet->user_id && event(new UserUpdated($planet->user_id));
        }
    }

    protected function sendHome(Movement $movement)
    {
        // The own planet could be lost in the meantime.
        if ($movement->end->user_id != $movement->user_id && $movement->user->capital_id) {
            $movement->fill(['start_id' => $movement->user->capital_id, 'end_id' => $movement->user->capital_id])
                ->unsetRelation('start')
                ->unsetRelation('end');
        }

        $this->fleetManager->sendHome($movement);
    }

    /**
     * Get the units of the guards with their technologies.
     *
     * @return Collection every fleet with its units
     */
    public function defenders(Planet $planet)
    {
        return $this->guards($planet)->each(
            fn (Movement $fleet) => $this->technologyManager->tune($fleet->user, $fleet->units, movement: $fleet)
        );
    }

    /**
     * The guards have fought.
     */
    public function lose(Movement $fleet, Planet $planet, $rate)
    {
        $losses = $fleet->units->mapWithKeys(fn (Unit $unit) => [$unit->id => (int) round($unit->pivot->quantity * $rate)]);

        if (! $losses->sum()) {
            return $losses;
        }

        $isLeft = $this->fleetManager->applyLosses($fleet, $losses);

        $this->tell($fleet->user, trans('messages.station.message_'.($isLeft ? 'fought' : 'destroyed'), [
            'planet' => $planet->display_name, 'user' => $planet->user->username, 'count' => $losses->sum(),
        ]));

        if (! $isLeft) {
            $fleet->delete();
        }

        event(new UserUpdated($fleet->user_id));

        return $losses;
    }

    /**
     * Get the attacks on the players.
     *
     * @return Collection
     */
    public function threats(array $userIds)
    {
        return Movement::with('user.alliance', 'end.user')
            ->whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])
            ->whereIn('end_id', Planet::whereIn('user_id', $userIds)->select('id'))
            ->where('ended_at', '>', Carbon::now())
            ->orderBy('ended_at')
            ->limit(50)
            ->get();
    }

    /**
     * Tell the alliance about an attack.
     */
    public function warn(Planet $planet)
    {
        $user = $planet->user;

        // Many waves are one line in the chat.
        if ($user->alliance_id && ! $user->is_bot && Cache::add("alliance-attack-{$this->key($planet)}", 1, 1800)) {
            $this->log($user->alliance, $user, 'member_attack', "{$user->username} ({$planet->display_name})");
        }
    }

    /**
     * Ask all friends and members for help against an attack.
     */
    public function call(User $user, $movementId)
    {
        $movement = $this->threats([$user->id])->firstWhere('id', $movementId);

        abort_unless((bool) $movement, 404);

        if (! Cache::add("alliance-call-{$this->key($movement->end)}", 1, 3600)) {
            $this->fail('called');
        }

        $values = [
            'user' => $user->username,
            'planet' => $movement->end->display_name,
            'time' => $movement->ended_at->copy()->setTimezone(config('game.admin_timezone'))->format('d.m.Y H:i'),
        ];

        if ($user->alliance) {
            $this->log($user->alliance, $user, 'help_call', "{$user->username} ({$movement->end->display_name})");
        }

        foreach ($user->companions()->where('is_enabled', true)->where('is_bot', false)->whereNotNull('started_at')->get() as $member) {
            $this->tell($member, trans('messages.station.message_call', $values));
            app(PushManager::class)->notify($member, 'attack', trans('messages.station.call_title', $values), trans('messages.station.message_call', $values));
            app(DiscordManager::class)->notify($member, 'attack', trans('messages.station.call_title', $values), trans('messages.station.message_call', $values));
        }
    }

    /**
     * Pay a shield for the planet of an ally.
     */
    public function shield(User $user, $planetId)
    {
        if (! config('game.alliance.can_shield')) {
            $this->fail('disabled');
        }

        DB::transaction(function () use ($user, $planetId) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $planet = $this->planet($user, $planetId);
            $cost = (int) config('game.shield.solarion_count');

            if (! $user->hasSolarion($cost)) {
                $this->fail('solarion');
            }

            if (! Cache::add("alliance-shield-{$this->key($planet)}", 1, static::SHIELD_PAUSE)) {
                $this->fail('shielded');
            }

            $user->decrementSolarion($cost);
            app(ShieldManager::class)->create($planet);

            AllianceTransfer::create([
                'alliance_id' => $user->isAlliedWith($planet->user) ? $user->alliance_id : null, 'sender_id' => $user->id, 'recipient_id' => $planet->user_id, 'kind' => AllianceTransfer::SHIELD,
            ]);

            $this->tell($planet->user, trans('messages.station.message_shield', ['user' => $user->username, 'planet' => $planet->display_name]));

            event(new PlanetUpdated($planet->id));
            event(new UserUpdated($user->id));
        });
    }

    /**
     * The season has planets with the same number.
     */
    protected function key(Planet $planet)
    {
        return (Universe::isSeason() ? 'season-' : '').$planet->id;
    }

    protected function log(Alliance $alliance, User $user, $event, $text)
    {
        $alliance->messages()->create(['user_id' => $user->id, 'event' => $event, 'message' => $text]);

        foreach ($alliance->members()->where('is_bot', false)->pluck('id') as $id) {
            event(new UserUpdated($id));
        }
    }

    protected function tell(User $user, $text)
    {
        if ($user->is_bot) {
            return;
        }

        $message = Message::create(['recipient_id' => $user->id, 'message' => $text]);

        $user->notify(new MessageSended($message->id, false));
    }

    protected function fail($error)
    {
        throw ValidationException::withMessages(['alliance' => trans("messages.station.error.{$error}")]);
    }
}
