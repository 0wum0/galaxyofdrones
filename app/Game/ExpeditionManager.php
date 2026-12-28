<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Models\Expedition;
use App\Models\ExpeditionLog;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\ExpeditionLogCreated;
use App\Support\Util;
use Carbon\Carbon;

class ExpeditionManager
{
    /**
     * The storage manager instance.
     *
     * @var StorageManager
     */
    protected $storageManager;

    /**
     * Constructor.
     */
    public function __construct(StorageManager $storageManager)
    {
        $this->storageManager = $storageManager;
    }

    /**
     * Create rand.
     *
     * @return Expedition
     */
    public function createRand(User $user)
    {
        $star = $user->findExpeditionStar();

        if (! $star) {
            return null;
        }

        $scoutUnit = $user->units()
            ->where('is_researched', true)
            ->where('type', Unit::TYPE_SCOUT)
            ->orderBy('units.id')
            ->first();

        if (! $scoutUnit) {
            return null;
        }

        $expedition = Expedition::create([
            'star_id' => $star->id,
            'user_id' => $user->id,
            'solarion' => config('game.expedition.solarion_count'),
            'experience' => 0,
            'ended_at' => Carbon::now()->addSeconds(config('game.expedition.expiration_time')),
        ]);

        $totalSupply = $user->planets->sum('supply') * $this->randSupplyMultiplier();

        $quantity = ceil(
            $totalSupply / $scoutUnit->supply
        );

        $expedition->units()->attach($scoutUnit->id, [
            'quantity' => $quantity,
        ]);

        $expedition->fill([
            'experience' => round($quantity * $scoutUnit->train_cost * config('game.expedition.experience_bonus')),
        ])->save();

        return $expedition;
    }

    /**
     * Create log.
     *
     * @return ExpeditionLog
     */
    public function createLog(Expedition $expedition)
    {
        $expeditionLog = ExpeditionLog::create([
            'star_id' => $expedition->star_id,
            'user_id' => $expedition->user_id,
            'solarion' => $expedition->solarion,
            'experience' => $expedition->experience,
        ]);

        foreach ($expedition->units as $unit) {
            $expeditionLog->units()->attach($unit->id, [
                'quantity' => $unit->pivot->quantity,
            ]);
        }

        $expeditionLog->user->notify(
            new ExpeditionLogCreated($expeditionLog->id)
        );

        return $expeditionLog;
    }

    /**
     * Finish.
     *
     * @throws \Exception|\Throwable
     */
    public function finish(Expedition $expedition)
    {
        $expedition->experience = (int) round(
            $expedition->experience * app(EventManager::class)->factor(EventManager::MISSION)
                * app(TechnologyManager::class)->factor($expedition->user, TechnologyManager::FIELDWORK)
        );

        $expedition->user->incrementSolarionAndExperience(
            $expedition->solarion, $expedition->experience
        );

        $this->storageManager->takeAll($expedition->user, $expedition->units);

        $this->createLog($expedition);

        app(TaskManager::class)->track($expedition->user, TaskManager::EXPEDITION);

        $expedition->delete();

        event(new PlanetUpdated($expedition->user->capital_id));
    }

    /**
     * Get a random supply multiplier.
     *
     * @return float
     */
    protected function randSupplyMultiplier()
    {
        return config('game.expedition.min_supply') + (config('game.expedition.max_supply') - config('game.expedition.min_supply')) * Util::randFloat();
    }
}
