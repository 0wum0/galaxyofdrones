<?php

namespace App\Game;

use App\Jobs\Upgrade as UpgradeJob;
use App\Models\Grid;
use App\Models\Upgrade;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * A building with the highest level can become a masterwork. Every star makes
 * it a little better and costs a lot of energy. A star is built like a level,
 * so it can be cancelled and made faster in the same way.
 */
class MasterworkManager
{
    const MAX_STARS = 5;

    /**
     * The energy of the stars, compared with the last level of the building.
     */
    const COSTS = [1 => 10, 2 => 40, 3 => 150, 4 => 600, 5 => 2500];

    public function __construct(protected Bus $bus)
    {
    }

    /**
     * @return bool
     */
    public static function isEnabled()
    {
        return (bool) config('game.masterwork.is_enabled');
    }

    /**
     * Get the bonus of the stars.
     *
     * @return float for example 0.08
     */
    public static function bonus($stars)
    {
        return static::isEnabled() ? min(static::MAX_STARS, (int) $stars) * config('game.masterwork.bonus') / 100 : 0;
    }

    /**
     * Get everything about the stars for the window of the building.
     *
     * @return array|null
     */
    public function state(Grid $grid)
    {
        if (! static::isEnabled() || ! $grid->building_id) {
            return null;
        }

        $isComplete = ! $grid->currentBuilding()->hasLowerLevel();

        // The lower levels only know the stars if they already have some.
        if (! $isComplete && ! $grid->masterwork) {
            return null;
        }

        return [
            'stars' => (int) $grid->masterwork,
            'max' => static::MAX_STARS,
            'bonus' => static::bonus($grid->masterwork),
            'is_resting' => ! $isComplete,
            'next' => $isComplete ? $this->next($grid) : null,
        ];
    }

    /**
     * Get the costs of the next star.
     *
     * @return array|null
     */
    public function next(Grid $grid)
    {
        $building = $grid->currentBuilding();
        $star = $grid->masterwork + 1;

        if (! static::isEnabled() || ! $building || $building->hasLowerLevel() || $star > static::MAX_STARS) {
            return null;
        }

        return [
            'star' => $star,
            'bonus' => static::bonus($star),
            'cost' => (int) round($building->construction_cost * static::COSTS[$star] * config('game.masterwork.cost_factor')),
            'time' => (int) round($building->construction_time * (1 + $star) / 2),
            'experience' => (int) round($building->construction_experience * $star),
        ];
    }

    /**
     * Start to build the next star.
     *
     * @return Upgrade
     */
    public function create(User $user, Grid $grid)
    {
        return DB::transaction(function () use ($user, $grid) {
            // Two fast taps only pay once.
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $grid = Grid::findOrFail($grid->id);
            $grid->planet->setRelation('user', $user);
            $next = $this->next($grid);

            if (! $next || $grid->upgrade || $grid->planet->user_id != $user->id || ! $user->hasEnergy($next['cost'])) {
                throw new BadRequestHttpException();
            }

            $user->decrementEnergy($next['cost']);

            $upgrade = Upgrade::create([
                'grid_id' => $grid->id,
                'level' => $grid->building->end_level + $next['star'],
                'ended_at' => Carbon::now()->addSeconds($next['time']),
            ]);

            $this->bus->dispatch((new UpgradeJob($upgrade->id))->delay($upgrade->remaining));

            return $upgrade;
        }, 3);
    }

    /**
     * Is it a star and not a normal level?
     *
     * @return bool
     */
    public function isStar(Upgrade $upgrade)
    {
        $grid = $upgrade->grid;

        return $grid->building && $upgrade->level > $grid->building->end_level && $grid->level >= $grid->building->end_level;
    }

    public function finish(Upgrade $upgrade)
    {
        $grid = $upgrade->grid;
        $user = $grid->planet->user;
        $next = $this->next($grid);

        $upgrade->delete();

        // Somebody has switched it off in the meantime.
        if (! $next) {
            return;
        }

        $grid->update(['masterwork' => $next['star']]);
        $user->incrementExperience($next['experience']);

        app(TaskManager::class)->track($user, TaskManager::BUILD);
        app(NewsManager::class)->masterwork($grid, $next['star']);

        app(PushManager::class)->notify($user, 'build', trans('messages.push.masterwork', [
            'name' => $grid->building->translation('name'),
            'count' => $next['star'],
        ]), $grid->planet->display_name);

        app(QueueManager::class)->start($grid->id);
    }

    /**
     * Give the energy back, but only for the time which is left.
     */
    public function cancel(Upgrade $upgrade)
    {
        if ($next = $this->next($upgrade->grid)) {
            $upgrade->grid->planet->user->incrementEnergy(
                round(min(1, $upgrade->remaining / max(1, $next['time'])) * $next['cost'])
            );
        }

        $upgrade->delete();
    }
}
