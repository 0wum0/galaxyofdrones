<?php

namespace App\Transformers;

use App\Game\NewsManager;
use App\Game\SkinManager;
use App\Models\Planet;
use App\Support\Universe;
use Illuminate\Contracts\Auth\Factory as Auth;

class PlanetFeatureTransformer extends Transformer
{
    /**
     * The auth instance.
     *
     * @var Auth
     */
    protected $auth;

    /**
     * Constructor.
     */
    public function __construct(Auth $auth)
    {
        $this->auth = $auth;
    }

    /**
     * {@inheritdoc}
     *
     * @param Planet $item
     */
    public function transform($item)
    {
        return [
            'type' => 'Feature',
            'properties' => [
                'id' => $item->id,
                'name' => ! $item->user_id && $item->enemy ? $item->enemy->name : $item->display_name,
                'type' => 'planet',
                'resource_id' => $item->resource_id,
                'size' => 32 + ($item->size * 16),
                'status' => $this->status($item),
                'skin' => SkinManager::chosen($item->user, SkinManager::PLANET),
                'is_boss' => ! $item->user_id && $item->enemy?->isBoss(),
                'is_artifact' => Universe::isArtifact($item),
                'is_swarm' => ! $item->user_id && $item->enemy?->isSwarm(),
                'image' => match (true) {
                    $item->user_id || ! $item->enemy => null,
                    $item->enemy->isCampaign() => NewsManager::image("campaign-boss-{$item->enemy->level}"),
                    $item->enemy->isTitan() => NewsManager::image('titan'),
                    default => null,
                },
            ],
            'geometry' => [
                'type' => 'Point',
                'coordinates' => [
                    $item->x, $item->y,
                ],
            ],
        ];
    }

    /**
     * Get the status.
     *
     * @return string
     */
    protected function status(Planet $planet)
    {
        if (! $planet->user_id) {
            return $planet->enemy ? 'enemy' : 'free';
        }

        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();

        if ($user) {
            if ($planet->id == $user->current_id) {
                return 'current';
            } elseif ($planet->user_id == $user->id) {
                return 'friendly';
            } elseif ($user->isCompanionOf($planet->user)) {
                return 'ally';
            }
        }

        if ($planet->id == $planet->user->capital_id) {
            return 'capital';
        }

        return 'hostile';
    }
}
