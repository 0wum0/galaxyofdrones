<?php

namespace App\Contracts\Battle;

use App\Models\BattleLog;
use App\Models\Movement;
use Illuminate\Support\Collection;

interface Simulator
{
    /**
     * Scout.
     *
     * @return BattleLog
     */
    public function scout(Movement $movement);

    /**
     * Attack. The other fleets fight together with the first one.
     *
     * @param Collection|Movement[]|null $partners
     *
     * @return BattleLog
     */
    public function attack(Movement $movement, ?Collection $partners = null);

    /**
     * Occupy.
     *
     * @return BattleLog
     */
    public function occupy(Movement $movement);
}
