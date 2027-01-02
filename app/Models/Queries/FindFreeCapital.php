<?php

namespace App\Models\Queries;

use App\Models\Planet;
use App\Models\User;
use App\Starmap\Generator;

trait FindFreeCapital
{
    /**
     * Find a free capital. Most players get neighbors, the others start
     * anywhere in the galaxy, but nobody starts right next to somebody else.
     * An invited player starts near the friend.
     *
     * @param int|null $friendId
     *
     * @return Planet|null
     */
    public static function findFreeCapital($friendId = null)
    {
        $free = Planet::starter()->toBase()->get(['id', 'x', 'y'])->shuffle();

        if ($free->isEmpty()) {
            return null;
        }

        $taken = Planet::whereNotNull('user_id')->toBase()->get(['id', 'x', 'y']);
        $gap = (int) config('game.start.gap');
        $isNear = fn ($planet, $x, $y, $distance) => ($planet->x - $x) ** 2 + ($planet->y - $y) ** 2 < $distance ** 2;
        $areas = [];

        $friend = $friendId ? $taken->firstWhere('id', User::whereKey($friendId)->value('capital_id')) : null;

        if ($friend) {
            // If it is full there, a bit further away is still better than far away.
            $distance = (int) config('game.start.neighbor_distance');
            $areas = [[$friend->x, $friend->y, $distance], [$friend->x, $friend->y, $distance * 2]];
        } elseif (mt_rand(1, 100) <= config('game.start.neighbor_chance')) {
            $home = $taken->whereIn('id', User::whereNotNull('started_at')->pluck('capital_id'))->shuffle()->first();

            if ($home) {
                $areas[] = [$home->x, $home->y, (int) config('game.start.neighbor_distance')];
            }
        }

        // At the edge of the galaxy there are too few planets around.
        $center = Generator::SIZE / 2;
        $areas[] = [$center, $center, Generator::SCALE * config('starmap.scale') * config('game.start.edge')];

        foreach ([$gap, $gap / 2, $gap / 4] as $distance) {
            foreach ($areas as [$x, $y, $radius]) {
                $planet = $free->first(
                    fn ($planet) => $isNear($planet, $x, $y, $radius)
                        && ! $taken->contains(fn ($other) => $isNear($planet, $other->x, $other->y, $distance))
                );

                if ($planet) {
                    return Planet::find($planet->id);
                }
            }
        }

        return Planet::find($free->first()->id);
    }
}
