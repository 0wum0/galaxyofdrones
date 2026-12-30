<?php

namespace App\Transformers;

use App\Game\CouncilManager;
use App\Game\DiscoveryManager;
use App\Game\MoonManager;
use App\Game\NewsManager;
use App\Game\SiegeManager;
use App\Models\Megastructure;
use App\Models\Moon;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Sector;
use App\Models\Unit;
use App\Models\Wormhole;
use App\Models\Wreck;
use App\Support\Bounds;
use App\Support\Language;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Support\Arr;

class DiscoveryTransformer extends Transformer
{
    /**
     * The list shows the discoveries in this distance.
     */
    const RANGE = 8000;

    /**
     * There are many moons, so only the next ones are interesting.
     */
    const MOON_RANGE = 2500;

    public function __construct(protected Auth $auth, protected DiscoveryManager $manager)
    {
    }

    /**
     * Get the list of the discoveries.
     *
     * @return array
     */
    public function index()
    {
        $user = $this->auth->guard()->user();
        $near = fn ($items, $count) => collect($items)
            ->filter(fn ($item) => $item['distance'] <= static::RANGE)
            ->sortBy('distance')
            ->take($count)
            ->values();

        $moonManager = app(MoonManager::class);

        return [
            'is_enabled' => $this->manager->isEnabled(),
            'own_moons' => $moonManager->moons()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Moon $moon) => $this->base($moon)),
            'moons' => $near($moonManager->moons()
                ->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', '!=', $user->id))
                ->whereBetween('x', [$user->current->x - static::MOON_RANGE, $user->current->x + static::MOON_RANGE])
                ->whereBetween('y', [$user->current->y - static::MOON_RANGE, $user->current->y + static::MOON_RANGE])
                ->get()
                ->map(fn (Moon $moon) => $this->base($moon)), 12),
            'wrecks' => $near($this->manager->wrecks($user)
                ->whereBetween('x', [$user->current->x - static::RANGE, $user->current->x + static::RANGE])
                ->whereBetween('y', [$user->current->y - static::RANGE, $user->current->y + static::RANGE])
                ->get()
                ->map(fn (Wreck $wreck) => $this->base($wreck)), 20),
            'wormholes' => $this->manager->wormholes()->map(fn (Wormhole $wormhole) => $this->base($wormhole))->values(),
            'works' => $near(app(SiegeManager::class)->structures()->get()->map(fn (Megastructure $structure) => $this->base($structure)), 12),
            'sectors' => $near($this->manager->sectors()->map(fn (Sector $sector) => $this->base($sector)), 12),
        ];
    }

    /**
     * {@inheritdoc}
     *
     * @param Sector|Wormhole|Wreck|Megastructure|Moon $item
     */
    public function transform($item)
    {
        $base = $this->base($item);

        if ($item instanceof Sector) {
            return $base + ['planets' => $this->planets($item)];
        }

        if ($item instanceof Wormhole) {
            return $base;
        }

        if ($item instanceof Megastructure) {
            return $base + $this->works($item);
        }

        if ($item instanceof Moon) {
            return $base + $this->moon($item);
        }

        $user = $this->auth->guard()->user();
        $resources = $item->resources;

        return $base + [
            'resources' => Resource::whereKey(array_keys($resources))->orderBy('sort_order')->get()
                ->map(fn (Resource $resource) => [
                    'id' => $resource->id,
                    'name' => $resource->translation('name'),
                    'quantity' => (int) $resources[$resource->id],
                ]),
            'total' => array_sum($resources),
            'hangars' => $this->manager->hangars($user, $item),
            'fleets' => Movement::with('user')->where('wreck_id', $item->id)->orderBy('ended_at')->get()
                ->map(fn (Movement $movement) => [
                    'id' => $movement->id,
                    'username' => $movement->user->username,
                    'is_own' => $movement->user_id == $user->id,
                    'remaining' => $movement->remaining,
                ]),
        ];
    }

    /**
     * Get the core of the galaxy, there is a truce.
     *
     * @return array
     */
    public function core()
    {
        $current = $this->auth->guard()->user()->current;
        $center = app(CouncilManager::class)->center();

        return [
            'id' => 0,
            'kind' => 'core',
            'x' => $center,
            'y' => $center,
            'distance' => (int) round(hypot($center - $current->x, $center - $current->y)),
        ];
    }

    /**
     * Get the values which are needed everywhere.
     *
     * @return array
     */
    protected function base($item)
    {
        $current = $this->auth->guard()->user()->current;
        $distance = fn ($x, $y) => (int) round(hypot($x - $current->x, $y - $current->y));

        $values = [
            'id' => $item->id,
            'x' => (int) $item->x,
            'y' => (int) $item->y,
            'distance' => $distance($item->x, $item->y),
        ];

        if ($item instanceof Sector) {
            return $values + ['kind' => 'sector', 'type' => $item->type, 'radius' => (int) $item->radius];
        }

        if ($item instanceof Megastructure) {
            return $values + [
                'kind' => 'works',
                'type' => $item->type,
                'name' => $item->name,
                'image' => NewsManager::image("megastructure-{$item->type}"),
                'level' => $item->level,
                'health' => $item->current_health,
                'alliance' => ['name' => $item->alliance->name, 'tag' => $item->alliance->tag],
                'is_own' => $item->alliance_id == $this->auth->guard()->user()->alliance_id,
            ];
        }

        if ($item instanceof Moon) {
            $user = $this->auth->guard()->user();

            return $values + [
                'kind' => 'moon',
                'name' => $item->name,
                'image' => NewsManager::image("moon-{$item->type}"),
                'username' => $item->user?->username,
                'is_own' => $item->user_id == $user->id,
                'is_friend' => $item->user_id && $user->isCompanionOf($item->user),
                'level' => $item->mine + $item->reactor + $item->radar + $item->fortress,
            ];
        }

        $values['remaining'] = max(0, (int) Carbon::now()->diffInSeconds($item->ended_at, false));

        if ($item instanceof Wreck) {
            return $values + ['kind' => 'wreck', 'has_blackbox' => $item->has_blackbox, 'is_asteroid' => $item->is_asteroid, 'is_secret' => (bool) $item->user_id];
        }

        // The nearer end is the entry for the player.
        $end = ['x' => (int) $item->end_x, 'y' => (int) $item->end_y, 'distance' => $distance($item->end_x, $item->end_y)];

        if ($end['distance'] < $values['distance']) {
            [$values, $end] = [$end + $values, ['x' => $values['x'], 'y' => $values['y'], 'distance' => $values['distance']]];
        }

        return $values + [
            'kind' => 'wormhole',
            'end' => $end,
            'length' => (int) round(hypot($item->end_x - $item->x, $item->end_y - $item->y)),
        ];
    }

    /**
     * Get the defense of the megastructure. Only the alliance knows the guards.
     *
     * @return array
     */
    protected function works(Megastructure $structure)
    {
        $user = $this->auth->guard()->user();
        $manager = app(SiegeManager::class);
        $isOwn = $structure->alliance_id == $user->alliance_id;
        [$action, $reason] = $manager->action($user, $structure);

        return [
            'remaining' => max(0, (int) Carbon::now()->diffInSeconds($structure->protected_until ?? Carbon::now(), false)),
            'defense' => $manager->defense($structure),
            'action' => $action,
            'reason' => $reason,
            'guards' => $isOwn ? $manager->guards($structure, false)->map(fn (Movement $movement) => $this->fleet($movement)) : [],
            'sieges' => $manager->sieges($structure)
                ->filter(fn (Movement $movement) => $isOwn || $movement->user_id == $user->id || $user->isCompanionOf($movement->user))
                ->map(fn (Movement $movement) => Arr::except($this->fleet($movement), 'units'))
                ->values(),
            'hangars' => $action ? $manager->hangars($user, $structure) : [],
        ];
    }

    /**
     * Get the buildings and the defense of the moon. Only friends know the guards.
     *
     * @return array
     */
    protected function moon(Moon $moon)
    {
        $user = $this->auth->guard()->user();
        $manager = app(MoonManager::class);
        $isOwn = $moon->user_id == $user->id;
        $isKnown = $isOwn || ($moon->user_id && $user->isCompanionOf($moon->user));
        [$action, $reason] = $manager->action($user, $moon);
        $fleets = $manager->fleets($moon);
        $isGuard = fn (Movement $movement) => $movement->is_joined || ($isKnown && ! $manager->isThreat($user, $movement));
        $protection = max(0, (int) Carbon::now()->diffInSeconds($moon->protected_until ?? Carbon::now(), false));

        return [
            // There is only one clock: the construction or the shield.
            'remaining' => $isOwn && $moon->building ? $moon->remaining : $protection,
            'protection' => $protection,
            'defense' => $manager->defense($moon),
            'action' => $action,
            'reason' => $reason,
            'count' => Moon::where('user_id', $user->id)->count(),
            'max_count' => (int) config('game.moon.max_per_player'),
            'energy' => (int) $user->energy,
            'moon_type' => (int) $moon->type,
            'is_eclipse' => $manager->power() > 1,
            'building' => $isOwn ? $moon->building : null,
            'buildings' => collect(MoonManager::BUILDINGS)->map(function ($value, $type) use ($manager, $moon) {
                $level = $moon->{$type};
                $isDone = $level >= MoonManager::MAX_LEVEL;
                $effect = fn ($level) => trans("messages.moon.types.{$type}.effect", ['value' => Language::number(
                    $type === Moon::FORTRESS ? $manager->defense((clone $moon)->forceFill([$type => $level, 'user_id' => $moon->user_id ?: 1])) : round($level * $value * $manager->power(), 1)
                )]);

                return [
                    'type' => $type,
                    'name' => trans("messages.moon.types.{$type}.name"),
                    'image' => NewsManager::image("moon-{$type}"),
                    'level' => $level,
                    'max_level' => MoonManager::MAX_LEVEL,
                    'effect' => $level ? $effect($level) : null,
                    'next_effect' => $isDone ? null : $effect($level + 1),
                    'cost' => $isDone ? null : $manager->cost($level + 1),
                ];
            })->values(),
            'guards' => $isKnown ? $fleets->filter($isGuard)->map(fn (Movement $movement) => $this->fleet($movement))->values() : [],
            'sieges' => $fleets->reject($isGuard)
                ->filter(fn (Movement $movement) => $isKnown || $movement->user_id == $user->id || $user->isCompanionOf($movement->user))
                ->map(fn (Movement $movement) => Arr::except($this->fleet($movement), 'units'))
                ->values(),
            'hangars' => $action ? app(SiegeManager::class)->hangars($user, $moon) : [],
        ];
    }

    /**
     * @return array
     */
    protected function fleet(Movement $movement)
    {
        return [
            'id' => $movement->id,
            'username' => $movement->user->username,
            'is_own' => $movement->user_id == $this->auth->guard()->user()->id,
            'is_joined' => $movement->is_joined,
            'remaining' => $movement->is_joined ? 0 : $movement->remaining,
            'units' => $movement->units->sortBy('sort_order')->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'name' => $unit->translation('name'),
                'quantity' => $unit->pivot->quantity,
            ])->values(),
        ];
    }

    /**
     * Get the free planets of the sector.
     *
     * @return \Illuminate\Support\Collection
     */
    protected function planets(Sector $sector)
    {
        return Planet::inBounds(new Bounds(
            $sector->x - $sector->radius, $sector->y - $sector->radius, $sector->x + $sector->radius, $sector->y + $sector->radius
        ))
            ->with('user')
            ->get()
            ->filter(fn (Planet $planet) => $sector->contains($planet->x, $planet->y))
            ->map(fn (Planet $planet) => [
                'id' => $planet->id,
                'name' => $planet->display_name,
                'resource_id' => $planet->resource_id,
                'username' => $planet->user?->username,
                'x' => $planet->x,
                'y' => $planet->y,
            ])
            ->values();
    }
}
