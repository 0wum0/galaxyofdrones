<?php

namespace App\Game;

use App\Jobs\Upgrade as UpgradeJob;
use App\Models\Grid;
use App\Models\QueueItem;
use App\Models\Upgrade;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Database\Eloquent\Collection;

class UpgradeManager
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
     * @return Upgrade
     */
    public function create(Grid $grid)
    {
        $building = $grid->upgradeBuilding();

        $grid->planet->user->decrementEnergy($building->construction_cost);

        $upgrade = Upgrade::create([
            'grid_id' => $grid->id,
            'level' => $building->level,
            'ended_at' => Carbon::now()->addSeconds(app(TaskManager::class)->guidedTime(
                $grid->planet->user, $building->construction_time, 'upgrade'
            )),
        ]);

        $this->bus->dispatch(
            (new UpgradeJob($upgrade->id))->delay($upgrade->remaining)
        );

        return $upgrade;
    }

    /**
     * Create all.
     *
     * @return Collection|Upgrade[]
     */
    public function createAll(User $user)
    {
        $upgrades = new Collection();
        $upgradeCost = $user->current->upgradeCost();

        foreach ($user->current->findNotEmptyGrids() as $grid) {
            $building = $grid->upgradeBuilding();

            if ($grid->upgrade || ! $building) {
                continue;
            }

            $upgrade = Upgrade::create([
                'grid_id' => $grid->id,
                'level' => $building->level,
                'ended_at' => Carbon::now()->addSeconds($building->construction_time),
            ]);

            $this->bus->dispatch(
                (new UpgradeJob($upgrade->id))->delay($upgrade->remaining)
            );

            $upgrades[] = $upgrade;
        }

        $user->decrementEnergyAndSolarion(
            $upgradeCost, config('game.upgrade.solarion_count')
        );

        return $upgrades;
    }

    /**
     * Finish.
     *
     * @throws \Exception|\Throwable
     */
    public function finish(Upgrade $upgrade)
    {
        if (app(MasterworkManager::class)->isStar($upgrade)) {
            app(MasterworkManager::class)->finish($upgrade);

            return;
        }

        $building = $upgrade->grid->upgradeBuilding();

        $upgrade->grid->update([
            'level' => $building->level,
        ]);

        $upgrade->grid->planet->user->incrementExperience(
            $building->construction_experience
        );

        app(TaskManager::class)->track($upgrade->grid->planet->user, TaskManager::BUILD);

        app(VoiceManager::class)->say($upgrade->grid->planet->user, VoiceManager::BUILDING, 'building', [
            'name' => $building->translation('name'),
            'level' => $building->level,
            'planet' => $upgrade->grid->planet->display_name,
        ]);

        app(PushManager::class)->notify($upgrade->grid->planet->user, 'build', trans('messages.push.build', [
            'name' => $building->translation('name'),
            'level' => $building->level,
        ]), $upgrade->grid->planet->display_name);

        $upgrade->delete();

        app(QueueManager::class)->start($upgrade->grid_id);
    }

    /**
     * Cancel.
     *
     * @throws \Exception|\Throwable
     */
    public function cancel(Upgrade $upgrade)
    {
        if (app(MasterworkManager::class)->isStar($upgrade)) {
            app(MasterworkManager::class)->cancel($upgrade);

            return;
        }

        $building = $upgrade->grid->upgradeBuilding();

        $energy = round(
            min(1, $upgrade->remaining / max(1, $building->construction_time)) * $building->construction_cost
        );

        $upgrade->grid->planet->user->incrementEnergy($energy);

        $upgrade->delete();

        // The planned levels need this one.
        QueueItem::where('grid_id', $upgrade->grid_id)->whereNull('unit_id')->delete();
    }
}
