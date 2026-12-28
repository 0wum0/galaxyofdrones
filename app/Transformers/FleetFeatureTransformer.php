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
        [$start, $end, , $interval] = $item->segment();

        return [
            'type' => 'Feature',
            'properties' => [
                'type' => 'fleet',
                'id' => $item->id,
                'status' => $this->manager->status($this->auth->guard()->user(), $item),
                'unit_id' => $this->manager->leader($item)?->id,
                'username' => $item->user->username,
                'interval' => max(0, (int) round($interval)),
                'start' => $start,
                'end' => $end,
                'path' => array_map(fn ($segment) => [$segment[0], $segment[1]], $item->segments()),
            ],
            'geometry' => [
                'type' => 'Point',
                'coordinates' => $item->position(),
            ],
        ];
    }
}
