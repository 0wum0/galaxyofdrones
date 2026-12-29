<?php

namespace App\Transformers;

use App\Game\DiscoveryManager;
use App\Game\EnemyManager;
use App\Game\EspionageManager;
use App\Game\FairnessManager;
use App\Game\InvasionManager;
use App\Game\WarManager;
use App\Models\Planet;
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
            'is_ally' => (bool) $this->user()?->isAlliedWith($item->user),
            'is_war' => $this->user() && app(WarManager::class)->isEnemy($this->user(), $item->user),
            'can_help' => (bool) $this->user()?->can('support', $item),
            'enemy' => $this->user() && ! $item->user_id && $item->enemy
                ? app(EnemyManager::class)->transform($item->enemy, $this->user())
                : null,
            'can_occupy' => $this->canOccupy($item),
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
            'has_world' => app(DiscoveryManager::class)->isEnabled(),
            'sector' => app(DiscoveryManager::class)->sectorAt($item->x, $item->y)?->type,
        ];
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
