<?php

namespace App\Transformers;

use App\Game\TechnologyManager;
use Illuminate\Contracts\Auth\Factory as Auth;

class ResourceAvailableTransformer extends ResourceTransformer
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
     * @param \App\Models\Resource $item
     */
    public function transform($item)
    {
        /** @var \App\Models\User $user */
        $user = $this->auth->guard()->user();

        $research = $user
            ? $item->findResearchByUser($user)
            : null;

        $item->researchFactor = app(TechnologyManager::class)->saving($user, TechnologyManager::LABORATORY);

        return array_merge(parent::transform($item), [
            'remaining' => $research
                ? $research->remaining
                : null,
        ]);
    }
}
