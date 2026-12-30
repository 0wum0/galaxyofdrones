<?php

namespace App\Battle;

use App\Game\CommanderManager;
use App\Game\DesignManager;
use App\Game\DiscoveryManager;
use App\Game\RepairManager;
use App\Game\TechnologyManager;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\Commander;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Estimates the result of an attack. It only knows what the player has seen
 * himself in the last report, never the real defense of the planet.
 */
class Forecast
{
    /**
     * Is there a forecast?
     *
     * @return bool
     */
    public function isEnabled()
    {
        return (bool) config('game.forecast.is_enabled');
    }

    /**
     * Find the last report of the player about the planet.
     *
     * @return BattleLog|null
     */
    public function report(User $user, Planet $planet)
    {
        return BattleLog::where('attacker_id', $user->id)
            ->where('end_id', $planet->id)
            ->where('defender_id', $planet->user_id)
            ->whereNull('enemy_type')
            ->where('created_at', '>', Carbon::now()->subHours((int) config('game.forecast.max_hours')))
            ->where(function ($query) {
                $query->whereIn('type', [BattleLog::TYPE_ATTACK, BattleLog::TYPE_OCCUPY])
                    ->orWhere(fn ($query) => $query->where('type', BattleLog::TYPE_SCOUT)->where('winner', BattleLog::WINNER_ATTACKER));
            })
            ->with('defenderUnits', 'buildings', 'resources')
            ->latest('id')
            ->first();
    }

    /**
     * Estimate the attack.
     *
     * @param Collection|Unit[] $units
     * @param Collection $quantities the quantities by unit
     *
     * @return array
     */
    public function make(User $user, Planet $planet, Collection $units, Collection $quantities)
    {
        $report = $this->report($user, $planet);

        if (! $report) {
            return ['report' => null];
        }

        app(TechnologyManager::class)->tune($user, $units);

        foreach ($units as $unit) {
            $unit->setRelation('pivot', (object) ['quantity' => (int) $quantities->get($unit->id)]);
        }

        $attack = $units->sum(fn (Unit $unit) => $unit->attack * $unit->pivot->quantity);
        $low = $this->defense($user, $planet, $report, $units);
        $high = $low * (1 + config('game.forecast.uncertainty') / 100);

        return [
            'report' => [
                'created_at' => $report->created_at->toDateTimeString(),
                'is_scout' => $report->type == BattleLog::TYPE_SCOUT,
            ],
            'attack' => (int) round($attack),
            'defense' => [(int) round($low), (int) round($high)],
            'result' => $attack ? $this->result($attack, $low, $high) : null,
        ] + ($attack ? $this->outcome($units, $report, $this->rates($attack, $low), $this->rates($attack, $high), app(CommanderManager::class)->chosen($user), $user) : []);
    }

    /**
     * Get the defense which is left after the report. The technologies of the
     * other player are unknown.
     *
     * @return float
     */
    protected function defense(User $user, Planet $planet, BattleLog $report, Collection $units)
    {
        $defense = $report->defenderUnits->sum(
            fn (Unit $unit) => $unit->defense * ($unit->pivot->quantity - $unit->pivot->losses)
        );

        $bonus = app(DiscoveryManager::class)->defenseBonus($planet);
        $breaker = app(DesignManager::class)->average($user, $units, 'breaker', 'attack');

        return $defense + (1 - $breaker) * $report->buildings->sum(function (Building $building) use ($bonus) {
            $level = $building->pivot->level - $building->pivot->losses;

            return $level > 0
                ? $building->applyModifiers(['level' => $level, 'defense_bonus' => $bonus])->defense
                : 0;
        });
    }

    /**
     * Get the loss rates of the attacker and the defender.
     *
     * @return float[]
     */
    protected function rates($attack, $defense)
    {
        return Simulator::lossRates($attack, $defense);
    }

    protected function result($attack, $low, $high)
    {
        if ($attack <= $low && $low) {
            return 'lose';
        }

        return $attack > $high || ! $high ? 'win' : 'close';
    }

    /**
     * Get the losses and the loot in the good and in the bad case.
     *
     * @return array
     */
    protected function outcome(Collection $units, BattleLog $report, array $good, array $bad, ?Commander $commander, User $user)
    {
        $own = $units->map(fn (Unit $unit) => [$unit, $unit->pivot->quantity]);
        $other = $report->defenderUnits->map(fn (Unit $unit) => [$unit, $unit->pivot->quantity - $unit->pivot->losses]);
        $rescue = $commander ? app(CommanderManager::class)->effects($commander)[CommanderManager::RESCUE] ?? 0 : 0;
        $losses = array_map(
            fn ($rates) => $this->losses($own, $rates[0] < 1 ? $rates[0] * (1 - $rescue / 100) : 1, $user), [$good, $bad]
        );

        $capacity = $units->sum(fn (Unit $unit) => $unit->capacity * ($unit->pivot->quantity - $losses[0][$unit->id]));
        $heavy = $units->where('type', Unit::TYPE_HEAVY_FIGHTER)
            ->sum(fn (Unit $unit) => $unit->pivot->quantity - $losses[0][$unit->id]);

        return [
            'quantity' => (int) $own->sum(1),
            'losses' => array_map('array_sum', $losses),
            'units' => $units->filter(fn (Unit $unit) => $unit->pivot->quantity > 0)->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'name' => $unit->translation('name'),
                'quantity' => $unit->pivot->quantity,
                'losses' => [$losses[0][$unit->id], $losses[1][$unit->id]],
            ])->values()->all(),
            // The bad case for the attacker is the good one for the defender.
            'enemy_quantity' => (int) $other->sum(1),
            'enemy_losses' => [
                array_sum($this->losses($other, $bad[1])),
                array_sum($this->losses($other, $good[1])),
            ],
            'loot' => (int) min(
                $report->resources->sum(fn ($resource) => $resource->pivot->quantity - $resource->pivot->losses),
                round($capacity * $good[1])
            ),
            'levels' => (int) min(
                $report->buildings->sum(fn (Building $building) => $building->pivot->level - $building->pivot->losses),
                round($heavy * $good[1])
            ),
        ];
    }

    /**
     * Get the losses by unit.
     *
     * @return int[]
     */
    protected function losses(Collection $units, $rate, ?User $user = null)
    {
        $rate = app(RepairManager::class)->rate($rate, $units, user: $user);

        return $units->mapWithKeys(fn ($item) => [$item[0]->id => (int) round($item[1] * $rate)])->all();
    }
}
