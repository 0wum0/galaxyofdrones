<?php

namespace App\Game;

use App\Events\PlanetUpdated;
use App\Jobs\Train as TrainJob;
use App\Models\Grid;
use App\Models\Training;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Events\Dispatcher as Event;

class TrainingManager
{
    /**
     * The bus instance.
     *
     * @var Bus
     */
    protected $bus;

    /**
     * The event instance.
     *
     * @var Event
     */
    protected $event;

    /**
     * Constructor.
     */
    public function __construct(Bus $bus, Event $event)
    {
        $this->bus = $bus;
        $this->event = $event;
    }

    /**
     * Create.
     *
     * @param int $quantity
     *
     * @return Training
     */
    public function create(Grid $grid, Unit $unit, $quantity)
    {
        $grid->planet->user->decrementEnergy($quantity * $unit->train_cost);

        $time = $quantity * $unit->train_time;

        // Not more than the introduction asks for.
        if ($quantity <= 5) {
            $time = app(TaskManager::class)->guidedTime($grid->planet->user, $time, TaskManager::TRAIN);
        }

        $training = Training::create([
            'grid_id' => $grid->id,
            'unit_id' => $unit->id,
            'quantity' => $quantity,
            'ended_at' => Carbon::now()->addSeconds($time),
        ]);

        $this->bus->dispatch(
            (new TrainJob($training->id))->delay($training->remaining)
        );

        return $training;
    }

    /**
     * Finish.
     *
     * @throws \Exception|\Throwable
     */
    public function finish(Training $training)
    {
        /** @var \App\Models\Population $population */
        $population = $training->grid->planet->populations()->firstOrNew([
            'unit_id' => $training->unit->id,
        ]);

        $population->setRelations([
            'planet' => $training->grid->planet,
            'unit' => $training->unit,
        ])->incrementQuantity($training->quantity);

        app(TaskManager::class)->track($training->grid->planet->user, TaskManager::TRAIN, $training->quantity);

        app(VoiceManager::class)->say($training->grid->planet->user, VoiceManager::DRONES, $training->quantity == 1 ? 'drone' : 'drones', [
            'name' => $training->unit->translation('name'),
            'quantity' => $training->quantity,
            'planet' => $training->grid->planet->display_name,
        ]);

        app(PushManager::class)->notify($training->grid->planet->user, 'build', trans('messages.push.training', [
            'name' => $training->unit->translation('name'),
            'quantity' => $training->quantity,
        ]), $training->grid->planet->display_name);

        $training->delete();

        app(QueueManager::class)->start($training->grid_id);

        $this->event->dispatch(
            new PlanetUpdated($training->grid->planet_id)
        );
    }

    /**
     * Cancel.
     *
     * @throws \Exception|\Throwable
     */
    public function cancel(Training $training)
    {
        app(TechnologyManager::class)->tune($training->grid->planet->user, $training->unit);

        $totalTime = $training->quantity * $training->unit->train_time;
        $totalCost = $training->quantity * $training->unit->train_cost;

        $energy = round(
            min(1, $training->remaining / max(1, $totalTime)) * $totalCost
        );

        $training->grid->planet->user->incrementEnergy($energy);

        $training->delete();

        app(QueueManager::class)->start($training->grid_id);
    }
}
