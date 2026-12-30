<?php

namespace App\Game;

use App\Models\Building;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;
use App\Support\Bounds;
use Illuminate\Support\Collection;

/**
 * The sensors of the planets find the fleets of the other players. The range
 * grows with the sensor tower, the technology and the drones on watch.
 */
class SensorManager
{
    /**
     * The sensors of the users who already asked for them.
     *
     * @var array
     */
    protected $sensors = [];

    public function __construct(protected TechnologyManager $technologyManager)
    {
    }

    /**
     * Without the sensors everyone sees everything.
     *
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.sensor.is_enabled');
    }

    /**
     * Get the range of a tower with this level.
     *
     * @return int
     */
    public function range(?User $user, $level, $sentries = 0)
    {
        $range = config('game.sensor.base_range')
            + $level * config('game.sensor.level_range')
            + min(config('game.sensor.max_drones'), $sentries) * config('game.sensor.drone_range');

        return (int) round($range * $this->technologyManager->factor($user, TechnologyManager::SENSOR));
    }

    /**
     * Get the range of the planet.
     *
     * @return int
     */
    public function rangeOf(Planet $planet)
    {
        return $this->range($planet->user, $this->level($planet), $this->sentries($planet, $planet->user));
    }

    /**
     * Get the sensors of the user.
     *
     * @return Collection the positions with the ranges
     */
    public function sensors(User $user)
    {
        return $this->sensors[$user->id] ??= $user->planets()
            ->with(['grids' => fn ($query) => $query->whereNotNull('building_id'), 'grids.building', 'populations.unit'])
            ->get()
            ->map(fn (Planet $planet) => [
                'id' => $planet->id,
                'x' => $planet->x,
                'y' => $planet->y,
                'range' => $this->range($user, $this->level($planet), $this->sentries($planet, $user)),
            ])
            ->toBase()
            ->merge(app(MoonManager::class)->radars($user));
    }

    /**
     * Do the sensors of the user reach this position?
     *
     * @return bool
     */
    public function canSee(User $user, $x, $y)
    {
        return ! $this->isEnabled()
            || $this->sensors($user)->contains(fn ($sensor) => hypot($sensor['x'] - $x, $sensor['y'] - $y) <= $sensor['range']);
    }

    /**
     * Get the ranges for the starmap.
     *
     * @return array
     */
    public function features(User $user, Bounds $bounds)
    {
        if (! $this->isEnabled()) {
            return [];
        }

        return $this->sensors($user)
            ->filter(fn ($sensor) => $sensor['x'] + $sensor['range'] >= $bounds->minX() && $sensor['x'] - $sensor['range'] <= $bounds->maxX()
                && $sensor['y'] + $sensor['range'] >= $bounds->minY() && $sensor['y'] - $sensor['range'] <= $bounds->maxY())
            ->map(fn ($sensor) => [
                'type' => 'Feature',
                'properties' => ['type' => 'sensor', 'id' => $sensor['id'], 'radius' => $sensor['range']],
                'geometry' => ['type' => 'Point', 'coordinates' => [$sensor['x'], $sensor['y']]],
            ])
            ->values()
            ->all();
    }

    /**
     * Forget the sensors.
     */
    public function forget()
    {
        $this->sensors = [];
    }

    protected function level(Planet $planet)
    {
        return (int) $planet->grids
            ->filter(fn (Grid $grid) => $grid->building?->type == Building::TYPE_SCOUT)
            ->max('level');
    }

    protected function sentries(Planet $planet, ?User $user)
    {
        $isSentry = fn (?Unit $unit) => $unit?->ability === Unit::ABILITY_SENSOR;

        return $planet->populations->filter(fn ($population) => $isSentry($population->unit))->sum('quantity')
            + ($user && $user->capital_id == $planet->id ? $user->units->filter($isSentry)->sum('pivot.quantity') : 0);
    }
}
