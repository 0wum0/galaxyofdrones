<?php

namespace App\Game;

use App\Jobs\Construction as ConstructionJob;
use App\Models\Building;
use App\Models\Construction;
use App\Models\Grid;
use Carbon\Carbon;
use Illuminate\Contracts\Bus\Dispatcher as Bus;

class ConstructionManager
{
    /**
     * The bus instance.
     *
     * @var Bus
     */
    protected $bus;

    /**
     * Constructor.
     */
    public function __construct(Bus $bus)
    {
        $this->bus = $bus;
    }

    /**
     * Create.
     *
     * @return Construction
     */
    public function create(Grid $grid, Building $building)
    {
        $grid->planet->user->decrementEnergy($building->construction_cost);

        $construction = Construction::create([
            'building_id' => $building->id,
            'grid_id' => $grid->id,
            'level' => $building->level,
            'ended_at' => Carbon::now()->addSeconds(app(TaskManager::class)->guidedTime(
                $grid->planet->user, $building->construction_time, TaskManager::constructionSteps($building->type)
            )),
        ]);

        $this->bus->dispatch(
            (new ConstructionJob($construction->id))->delay($construction->remaining)
        );

        return $construction;
    }

    /**
     * Finish.
     *
     * @throws \Exception|\Throwable
     */
    public function finish(Construction $construction)
    {
        $construction->building->applyModifiers([
            'level' => $construction->level,
        ]);

        $construction->grid->update([
            'building_id' => $construction->building->id,
            'level' => $construction->building->level,
        ]);

        $construction->grid->planet->user->incrementExperience(
            $construction->building->construction_experience
        );

        app(TaskManager::class)->track($construction->grid->planet->user, TaskManager::BUILD);

        app(VoiceManager::class)->say($construction->grid->planet->user, VoiceManager::BUILDING, 'building', [
            'name' => $construction->building->translation('name'),
            'level' => $construction->level,
            'planet' => $construction->grid->planet->display_name,
        ]);

        app(PushManager::class)->notify($construction->grid->planet->user, 'build', trans('messages.push.build', [
            'name' => $construction->building->translation('name'),
            'level' => $construction->level,
        ]), $construction->grid->planet->display_name);

        $construction->delete();
    }

    /**
     * Cancel.
     *
     * @throws \Exception|\Throwable
     */
    public function cancel(Construction $construction)
    {
        $construction->building->applyModifiers([
            'level' => $construction->level,
            'construction_time_bonus' => $construction->grid->planet->construction_time_bonus,
            'construction_cost_penalty' => $construction->grid->planet->user->constructionPenalty(),
        ]);

        $energy = round(
            min(1, $construction->remaining / max(1, $construction->building->construction_time)) * $construction->building->construction_cost
        );

        $construction->grid->planet->user->incrementEnergy($energy);

        $construction->delete();
    }
}
