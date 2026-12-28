<?php

namespace App\Transformers;

use App\Game\TechnologyManager;

class ProducerTransformer extends Transformer
{
    /**
     * The resource transformer instance.
     *
     * @var ResourceTransformer
     */
    protected $resourceTransfomer;

    /**
     * Constructor.
     */
    public function __construct(ResourceTransformer $resourceTransfomer)
    {
        $this->resourceTransfomer = $resourceTransfomer;
    }

    /**
     * {@inheritdoc}
     *
     * @param \App\Models\Grid $item
     */
    public function transform($item)
    {
        $user = $item->planet->user;
        $factor = app(TechnologyManager::class)->factor($user, TechnologyManager::REFINERY);

        return [
            'resources' => $this->resourceTransfomer->transformCollection(
                $user->findResearchedResources()
            )->map(fn ($resource) => ['efficiency' => $resource['efficiency'] * $factor] + $resource),
        ];
    }
}
