<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Models\Construction;
use App\Models\Moon;
use App\Models\Research;
use App\Models\Resource;
use App\Models\Training;
use App\Models\Unit;
use App\Models\Upgrade;
use App\Models\User;
use App\Models\UserTechnology;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Skips a part of the time for Solarion. The fleets always need their time,
 * because nobody could react to an attack otherwise.
 */
class SpeedupManager
{
    const GRIDS = [
        'construction' => Construction::class,
        'upgrade' => Upgrade::class,
        'training' => Training::class,
    ];

    const RESEARCHES = [
        'resource' => Resource::class,
        'unit' => Unit::class,
    ];

    /**
     * Use the Solarion.
     *
     * @return array|null null if there is not enough Solarion
     */
    public function skip(User $user, $type, $id)
    {
        abort_unless(config('game.speedup.is_enabled'), 404);

        return DB::transaction(function () use ($user, $type, $id) {
            /** @var User $user */
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $item = $this->query($user, $type, $id)->lockForUpdate()->first();

            if (! $item || $item->remaining < 1) {
                throw new BadRequestHttpException();
            }

            $cost = (int) config('game.speedup.cost');

            if (! $user->hasSolarion($cost)) {
                return null;
            }

            $user->decrementSolarion($cost);

            $endedAt = $item->ended_at->copy()->subSeconds((int) config('game.speedup.seconds'));

            if ($endedAt->lte(Carbon::now())) {
                $item->update(['ended_at' => Carbon::now()]);
                app(CompletionManager::class)->finish($item::class, $item->getKey());
                $remaining = 0;
            } else {
                $item->update(['ended_at' => $endedAt]);

                if (isset(static::GRIDS[$type])) {
                    event(new PlanetUpdated($item->grid->planet_id));
                }

                $remaining = $item->remaining;
            }

            return [
                'remaining' => $remaining,
                'solarion' => (int) User::whereKey($user->id)->value('solarion'),
            ];
        }, 3);
    }

    /**
     * Find the item, but only if it belongs to the player.
     *
     * @return Builder
     */
    protected function query(User $user, $type, $id)
    {
        if (isset(static::GRIDS[$type])) {
            return static::GRIDS[$type]::where('grid_id', (int) $id)
                ->whereHas('grid.planet', fn ($query) => $query->where('user_id', $user->id));
        }

        if (isset(static::RESEARCHES[$type])) {
            return Research::where('user_id', $user->id)
                ->where('researchable_type', static::RESEARCHES[$type])
                ->where('researchable_id', (int) $id);
        }

        if ($type === 'moon') {
            return Moon::where('user_id', $user->id)->whereKey((int) $id)->whereNotNull('ended_at');
        }

        abort_unless($type === 'technology', 404);

        return UserTechnology::where('user_id', $user->id)->where('type', $id)->whereNotNull('ended_at');
    }
}
