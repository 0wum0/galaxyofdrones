<?php

namespace App\Game;

use App\Events\UserUpdated;
use App\Models\Alliance;
use App\Models\AllianceDonation;
use App\Models\Megastructure;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The big buildings which an alliance builds together.
 */
class MegastructureManager
{
    const MAX_LEVEL = 5;

    /**
     * The icon, the bonus of each level in percent and the factor of the cost.
     */
    const TYPES = [
        Megastructure::GATE => ['fa-dungeon', 10, 1],
        Megastructure::SHIPYARD => ['fa-industry', 5, 0.8],
        Megastructure::DYSON => ['fa-sun', 4, 1.2],
    ];

    /**
     * The cost of the first level and the growth.
     */
    const ENERGY = 20000;
    const MATERIAL = 10000;
    const GROWTH = 2.2;

    /**
     * The levels by the alliance. They are needed often, so they are loaded once.
     *
     * @var array
     */
    protected $levels = [];

    public function __construct(protected StorageManager $storageManager, protected MarketManager $marketManager)
    {
    }

    /**
     * Load the levels again.
     */
    public function forget()
    {
        $this->levels = [];
    }

    /**
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.megastructure.is_enabled');
    }

    /**
     * Get the bonus for the player, for example 0.1.
     *
     * @return float
     */
    public function bonus(?User $user, $type)
    {
        if (! $user?->alliance_id || ! $this->isEnabled()) {
            return 0;
        }

        $levels = $this->levels[$user->alliance_id] ??= Megastructure::where('alliance_id', $user->alliance_id)
            ->pluck('level', 'type')
            ->all();

        return min(static::MAX_LEVEL, $levels[$type] ?? 0) * static::TYPES[$type][1] / 100;
    }

    /**
     * Get the factor for the flight time. The gate connects the planets of the alliance.
     *
     * @return float
     */
    public function flightFactor(Planet $start, Planet $end)
    {
        $user = $start->user_id && $end->user_id ? $start->user : null;

        if (! $user?->alliance_id || ($end->user_id != $user->id && $end->user?->alliance_id != $user->alliance_id)) {
            return 1;
        }

        return 1 - $this->bonus($user, Megastructure::GATE);
    }

    /**
     * Get the energy and the material for the level.
     *
     * @return int[]
     */
    public function cost($type, $level)
    {
        $factor = static::TYPES[$type][2] * static::GROWTH ** ($level - 1) * config('game.megastructure.cost_factor');
        $round = fn ($value) => (int) max(1, round($value * $factor / 100) * 100);

        return ['energy' => $round(static::ENERGY), 'material' => $round(static::MATERIAL)];
    }

    /**
     * Get everything for the page.
     *
     * @return array
     */
    public function state(User $user)
    {
        $siegeManager = app(SiegeManager::class);
        $alliance = $user->alliance;
        $structures = Megastructure::where('alliance_id', $alliance->id)->get()->keyBy('type');

        return [
            'is_enabled' => $this->isEnabled(),
            'energy' => (int) $user->energy,
            'items' => collect(array_keys(static::TYPES))->map(function ($type) use ($structures, $siegeManager) {
                $structure = $structures->get($type) ?? new Megastructure(['type' => $type]);
                $level = min(static::MAX_LEVEL, $structure->level);
                $isDone = $level >= static::MAX_LEVEL;
                $effect = fn ($level) => trans("messages.megastructure.types.{$type}.effect", ['value' => $level * static::TYPES[$type][1]]);

                return [
                    'type' => $type,
                    'place' => $level && $structure->x !== null && $siegeManager->isEnabled() ? [
                        'id' => $structure->id,
                        'health' => $structure->current_health,
                        'guards' => $siegeManager->guards($structure)->sum(fn ($guard) => $guard->units->sum('pivot.quantity')),
                        'sieges' => $siegeManager->sieges($structure)->count(),
                    ] : null,
                    'icon' => static::TYPES[$type][0],
                    'image' => NewsManager::image("megastructure-{$type}"),
                    'name' => $structure->name,
                    'description' => trans("messages.megastructure.types.{$type}.description"),
                    'level' => $level,
                    'max_level' => static::MAX_LEVEL,
                    'effect' => $level ? $effect($level) : null,
                    'next_effect' => $isDone ? null : $effect($level + 1),
                    'energy' => $structure->energy,
                    'material' => $structure->material,
                    'cost' => $isDone ? null : $this->cost($type, $level + 1),
                ];
            }),
            'resources' => Resource::orderBy('sort_order')->get()->map(fn (Resource $resource) => [
                'id' => $resource->id,
                'name' => $resource->translation('name'),
                'value' => $this->marketManager->value($resource),
                'quantity' => $this->storageManager->available($user, $resource),
            ])->where('quantity', '>', 0)->values(),
            'donations' => AllianceDonation::with('user')
                ->where('alliance_id', $alliance->id)
                ->orderByRaw('energy + material desc')
                ->orderBy('id')
                ->limit(10)
                ->get()
                ->map(fn (AllianceDonation $donation) => [
                    'username' => $donation->user->username,
                    'is_own' => $donation->user_id == $user->id,
                    'energy' => (int) $donation->energy,
                    'material' => (int) $donation->material,
                ]),
        ];
    }

    /**
     * Give energy or a resource. Nobody gives more than needed.
     */
    public function donate(User $user, $type, int $energy, ?Resource $resource = null, int $quantity = 0)
    {
        DB::transaction(function () use ($user, $type, $energy, $resource, $quantity) {
            $alliance = Alliance::whereKey($user->alliance_id)->lockForUpdate()->first();
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            if (! $this->isEnabled() || ! $alliance || $user->alliance_id != $alliance->id) {
                $this->fail('disabled');
            }

            $structure = Megastructure::firstOrNew(['alliance_id' => $alliance->id, 'type' => $type]);

            if ($structure->level >= static::MAX_LEVEL) {
                $this->fail('done');
            }

            $cost = $this->cost($type, $structure->level + 1);
            $energy = min($energy, max(0, $cost['energy'] - $structure->energy));
            $material = 0;

            if ($energy > 0) {
                if (! $user->hasEnergy($energy)) {
                    $this->fail('energy');
                }

                $user->decrementEnergy($energy);
            }

            if ($resource && $quantity > 0) {
                $value = max(0.01, $this->marketManager->value($resource));
                $rest = max(0, $cost['material'] - $structure->material);
                $quantity = min($quantity, (int) ceil(round($rest / $value, 4)));

                if ($quantity > $this->storageManager->available($user, $resource)) {
                    $this->fail('resource');
                }

                $this->storageManager->take($user, $resource, $quantity);
                $material = (int) min($rest, round($quantity * $value));
            }

            if (! $energy && ! $material) {
                $this->fail('nothing');
            }

            $structure->energy += $energy;
            $structure->material += $material;

            $donation = AllianceDonation::firstOrNew(['alliance_id' => $alliance->id, 'user_id' => $user->id]);
            $donation->energy += $energy;
            $donation->material += $material;
            $donation->save();

            $isFinished = $structure->energy >= $cost['energy'] && $structure->material >= $cost['material'];

            if ($isFinished) {
                $structure->fill(['level' => $structure->level + 1, 'energy' => 0, 'material' => 0]);
            }

            $structure->save();

            if ($isFinished && $structure->x === null) {
                app(SiegeManager::class)->place($structure);
            }

            if ($isFinished) {
                $this->finish($alliance, $structure);
            }

            foreach ($alliance->members()->where('is_bot', false)->pluck('id') as $id) {
                event(new UserUpdated($id));
            }
        });
    }

    /**
     * A bot helps from time to time with a small part of its energy.
     */
    public function donateAsBot(User $bot)
    {
        $energy = (int) floor($bot->energy / 20);

        if (! $bot->alliance_id || ! $this->isEnabled() || $energy < 100 || mt_rand(1, 10) > 1) {
            return;
        }

        $levels = Megastructure::where('alliance_id', $bot->alliance_id)->get()->keyBy('type');

        // Bots only help with projects of the players.
        $type = $levels
            ->filter(fn (Megastructure $structure) => $structure->level < static::MAX_LEVEL
                && $structure->energy + $structure->material > 0
                && $structure->energy < $this->cost($structure->type, $structure->level + 1)['energy'])
            ->keys()
            ->first();

        if ($type) {
            $this->donate($bot, $type, $energy);
        }
    }

    /**
     * The player has joined or left the alliance.
     */
    public function syncMember(User $user, $allianceId)
    {
        if (Megastructure::where('alliance_id', $allianceId)->where('type', Megastructure::DYSON)->where('level', '>', 0)->exists()) {
            app(TechnologyManager::class)->sync($user->id);
        }
    }

    /**
     * Calculate the planets of all members.
     */
    public function syncAlliance(Alliance $alliance)
    {
        foreach ($alliance->members()->orderBy('id')->pluck('id') as $id) {
            app(TechnologyManager::class)->sync($id);
        }
    }

    protected function finish(Alliance $alliance, Megastructure $structure)
    {
        $alliance->messages()->create([
            'event' => 'megastructure',
            'message' => trans('messages.megastructure.title', ['name' => $structure->name, 'level' => $structure->level]),
        ]);

        app(NewsManager::class)->megastructure($alliance, $structure);

        if ($structure->type === Megastructure::DYSON) {
            $this->syncAlliance($alliance);
        }
    }

    /**
     * @throws ValidationException
     */
    protected function fail($error)
    {
        throw ValidationException::withMessages(['alliance' => trans("messages.megastructure.error.{$error}")]);
    }
}
