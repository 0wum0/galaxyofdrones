<?php

namespace App\Transformers;

use App\Game\FleetManager;
use Illuminate\Contracts\Auth\Factory as Auth;

class FleetFeatureTransformer extends Transformer
{
    public function __construct(protected Auth $auth, protected FleetManager $manager)
    {
    }

    /**
     * Get the fleet as a geojson point which flies to its destination.
     *
     * @param  \App\Models\Movement  $item
     * @return array
     */
    public function transform($item)
    {
        return [
            'type' => 'Feature',
            'properties' => [
                'type' => 'fleet',
                'id' => $item->id,
                'status' => $this->manager->status($this->auth->guard()->user(), $item),
                'unit_id' => $this->manager->leader($item)?->id,
                'username' => $item->user->username,
                'interval' => $item->remaining,
                'start' => $item->origin(),
                'end' => $item->destination(),
            ],
            'geometry' => [
                'type' => 'Point',
                'coordinates' => $item->position(),
            ],
        ];
    }
}
