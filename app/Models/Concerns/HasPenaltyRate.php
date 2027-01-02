<?php

namespace App\Models\Concerns;

use App\Game\FocusManager;
use App\Game\SupportManager;
use App\Game\TechnologyManager;
use App\Models\Planet;
use App\Support\Bounds;

trait HasPenaltyRate
{
    /**
     * The factor of the prices for buildings, it stays the same during a request.
     *
     * @var float|null
     */
    protected $purchaseFactor;

    /**
     * The share of the research time because of the focus of the planets.
     *
     * @var float|null
     */
    protected $researchFactor;

    /**
     * @return float
     */
    public function researchFactor()
    {
        return $this->researchFactor ??= app(FocusManager::class)->researchFactor($this)
            * app(SupportManager::class)->researchFactor($this);
    }

    /**
     * Get the penalty for the costs of the buildings. It is negative if a technology makes them cheaper.
     *
     * @return float
     */
    public function constructionPenalty()
    {
        $this->purchaseFactor ??= app(TechnologyManager::class)->saving($this, TechnologyManager::PURCHASE);

        return (1 + $this->penalty_rate) * $this->purchaseFactor - 1;
    }

    /**
     * Calculate the penalty rate.
     *
     * @return float
     */
    public function calculatePenaltyRate()
    {
        if (! $this->capital_id) {
            return 0;
        }

        $bounds = new Bounds(
            $this->capital->x - config('game.planet.penalty_step'),
            $this->capital->y - config('game.planet.penalty_step'),
            $this->capital->x + config('game.planet.penalty_step'),
            $this->capital->y + config('game.planet.penalty_step')
        );

        $surroundingPlanetCount = Planet::inBounds($bounds)
            ->where('user_id', '=', $this->id)
            ->where('id', '!=', $this->capital_id)
            ->count();

        $planetCount = $this->planets()
            ->where('id', '!=', $this->capital_id)
            ->count();

        $planetFrequency = 1;

        if ($planetCount > 0) {
            $planetFrequency = $surroundingPlanetCount / $planetCount;
        }

        if ($planetFrequency < config('game.planet.penalty_rate')) {
            return 1 - round($planetFrequency, 2);
        }

        return 0;
    }
}
