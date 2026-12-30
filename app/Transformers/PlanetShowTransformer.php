<?php

namespace App\Transformers;

use App\Game\DecorManager;
use App\Game\DiscoveryManager;
use App\Game\EnemyManager;
use App\Game\EspionageManager;
use App\Game\FairnessManager;
use App\Game\FocusManager;
use App\Game\InvasionManager;
use App\Game\MoonManager;
use App\Game\NewsManager;
use App\Game\WarManager;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\Unit;
use App\Support\Universe;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Translation\Translator;

class PlanetShowTransformer extends Transformer
{
    /**
     * The auth instance.
     *
     * @var Auth
     */
    protected $auth;

    /**
     * The translator instance.
     *
     * @var Translator
     */
    protected $translator;

    /**
     * Constructor.
     */
    public function __construct(Auth $auth, Translator $translator)
    {
        $this->auth = $auth;
        $this->translator = $translator;
    }

    /**
     * {@inheritdoc}
     *
     * @param \App\Models\Planet $item
     */
    public function transform($item)
    {
        return [
            'id' => $item->id,
            'resource_id' => $item->resource_id,
            'user_id' => $item->user_id,
            'resource_count' => $item->resource_count,
            'username' => $item->user_id
                ? $item->user->username
                : $this->translator->get('messages.free'),
            'alliance' => $item->user?->alliance?->tag,
            'is_ally' => (bool) $this->user()?->isCompanionOf($item->user),
            'is_war' => $this->user() && app(WarManager::class)->isEnemy($this->user(), $item->user),
            'can_help' => (bool) $this->user()?->can('support', $item),
            'enemy' => $this->user() && ! $item->user_id && $item->enemy
                ? app(EnemyManager::class)->transform($item->enemy, $this->user())
                : null,
            'can_occupy' => $this->canOccupy($item),
            'occupy_obstacle' => $this->user()?->occupyObstacle($item),
            'resource' => $this->resource($item),
            'slot_count' => $item->grids()->where('type', Grid::TYPE_PLAIN)->count(),
            'settler' => $this->settler(),
            'has_shield' => $item->hasShield(),
            'block_reason' => $this->user()
                ? app(FairnessManager::class)->blockReason($this->user(), $item->user, $item)
                : null,
            'ends_protection' => $this->user() && app(FairnessManager::class)->endsProtection($this->user(), $item->user),
            'bounty' => (int) $item->user?->bounty,
            'travel_time' => $this->travelTime($item),
            'has_passage' => $this->hasPassage($item),
            'is_infested' => app(InvasionManager::class)->isInfested($item->x, $item->y),
            'post' => $this->post($item),
            'is_artifact' => Universe::isArtifact($item),
            'moon' => $this->moon($item),
            'focus' => FocusManager::badge($item),
            'decor' => DecorManager::of($item),
            'has_world' => app(DiscoveryManager::class)->isEnabled(),
            'sector' => app(DiscoveryManager::class)->sectorAt($item->x, $item->y)?->type,
        ];
    }

    /**
     * Get the moon of the planet.
     *
     * @return array|null
     */
    protected function moon(Planet $planet)
    {
        $moon = $this->user() ? app(MoonManager::class)->moons()->where('planet_id', $planet->id)->first() : null;

        return $moon ? [
            'id' => $moon->id,
            'image' => NewsManager::image("moon-{$moon->type}"),
            'username' => $moon->user?->username,
        ] : null;
    }

    /**
     * Can occupy?
     *
     * @return bool
     */
    protected function canOccupy(Planet $planet)
    {
        $user = $this->user();

        if ($user) {
            return $user->canOccupy($planet);
        }

        return false;
    }

    /**
     * Get the resource and what has to be researched for it.
     *
     * @return array
     */
    protected function resource(Planet $planet)
    {
        $user = $this->user();
        $researched = $user ? $user->resources()->where('is_researched', true)->pluck('resources.id') : collect();
        $isResearched = $researched->contains($planet->resource_id);

        // The resources are researched one after the other.
        $missing = $isResearched ? collect() : Resource::whereNotIn('id', $researched)
            ->where('sort_order', '<', $planet->resource->sort_order)
            ->orderBy('sort_order')
            ->get();

        return [
            'name' => $planet->resource->translation('name'),
            'efficiency' => $planet->resource->efficiency,
            'is_researched' => $isResearched,
            'before' => $missing->map(fn (Resource $resource) => $resource->translation('name'))->implode(', '),
        ];
    }

    /**
     * Has the current planet enough settlers?
     *
     * @return array|null
     */
    protected function settler()
    {
        $user = $this->user();
        $unit = $user?->current ? Unit::findByType(Unit::TYPE_SETTLER) : null;

        return $unit ? [
            'name' => $unit->translation('name'),
            'quantity' => (int) $user->current->findPopulationByUnit($unit)?->quantity,
            'needed' => (int) config('game.planet.settler_count'),
            'is_researched' => $user->hasUnit($unit),
        ] : null;
    }

    /**
     * Get the travel from current planet.
     *
     * @return int
     */
    protected function travelTime(Planet $planet)
    {
        $user = $this->user();

        if ($user) {
            return $user->current->travelTimeTo($planet);
        }

        return 0;
    }

    /**
     * Get the authenticated user.
     *
     * @return \App\Models\User
     */
    protected function user()
    {
        return $this->auth->guard()->user();
    }

    /**
     * Can the scouts hide a listening post?
     *
     * @return array|null
     */
    protected function post(Planet $planet)
    {
        $user = $this->user();
        $obstacle = $user ? app(EspionageManager::class)->obstacle($user, $planet) : 'disabled';

        return $obstacle === 'disabled' ? null : [
            'cost' => (int) config('game.espionage.cost'),
            'exists' => $obstacle === 'exists',
            'error' => $obstacle ? $this->translator->get("messages.espionage.error.{$obstacle}") : null,
        ];
    }

    /**
     * Does the way lead through a wormhole?
     *
     * @return bool
     */
    protected function hasPassage(Planet $planet)
    {
        $current = $this->user()?->current;

        return $current && app(DiscoveryManager::class)->route($current->x, $current->y, $planet->x, $planet->y)[1] !== null;
    }
}
