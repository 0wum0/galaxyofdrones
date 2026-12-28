<?php

namespace App\Transformers;

use App\Game\EventManager;
use App\Game\TechnologyManager;
use App\Models\Mission;
use App\Models\Resource;

class MissionTransformer extends Transformer
{
    /**
     * {@inheritdoc}
     *
     * @param Mission $item
     */
    public function transform($item)
    {
        $factor = app(EventManager::class)->factor(EventManager::MISSION)
            * app(TechnologyManager::class)->factor($item->user, TechnologyManager::FIELDWORK);

        return [
            'id' => $item->id,
            'energy' => (int) round($item->energy * $factor),
            'experience' => (int) round($item->experience * $factor),
            'remaining' => $item->remaining,
            'resources' => $this->resources($item),
        ];
    }

    /**
     * Get the resources.
     *
     * @return array
     */
    protected function resources(Mission $mission)
    {
        return $mission->resources->transform(function (Resource $resource) {
            return [
                'id' => $resource->id,
                'name' => $resource->translation('name'),
                'description' => $resource->translation('description'),
                'quantity' => $resource->pivot->quantity,
            ];
        });
    }
}
