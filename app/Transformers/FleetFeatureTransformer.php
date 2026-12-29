<?php

namespace App\Transformers;

use App\Game\FleetManager;
use App\Game\SkinManager;
use App\Models\Movement;
use App\Models\Unit;
use Illuminate\Contracts\Auth\Factory as Auth;

class FleetFeatureTransformer extends Transformer
{
    /**
     * The number of the shown ships with the drones which are needed for it.
     */
    const FORMATIONS = [1 => 0, 3 => 5, 5 => 30, 7 => 200];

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
        $leader = $this->manager->leader($item);

        return [
            'type' => 'Feature',
            'properties' => [
                'type' => 'fleet',
                'id' => $item->id,
                'status' => $this->manager->status($this->auth->guard()->user(), $item),
                'unit_id' => $leader?->id,
                'ships' => $this->ships($item, $leader),
                'skin' => SkinManager::chosen($item->user, SkinManager::DRONE),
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

    /**
     * Get the ships of the formation, the leader is the first one. More drones make a bigger
     * formation, but it never tells more than the estimate.
     *
     * @return array the ids of the units
     */
    protected function ships(Movement $item, ?Unit $leader)
    {
        $total = FleetTransformer::estimate($item->units->sum('pivot.quantity'));
        $size = collect(static::FORMATIONS)->filter(fn ($minimum) => $total >= $minimum)->keys()->last();
        $units = $item->units->sortBy('sort_order')->sortByDesc(fn (Unit $unit) => $unit->id === $leader?->id)->pluck('id')->values();

        // Every type has a place, the ships at the sides are the same.
        return $units->isEmpty() ? [] : array_map(
            fn ($place) => $units[(int) ceil($place / 2) % $units->count()], range(0, $size - 1)
        );
    }
}
