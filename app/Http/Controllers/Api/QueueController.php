<?php

namespace App\Http\Controllers\Api;

use App\Game\QueueManager;
use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\Grid;
use App\Models\QueueItem;
use App\Models\Unit;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class QueueController extends Controller
{
    /**
     * Constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
        $this->middleware('verified');
        $this->middleware('player');
    }

    /**
     * Plan the next level of a building.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeUpgrade(Grid $grid, QueueManager $manager)
    {
        $this->authorize('friendly', $grid->planet);

        if (! $grid->building_id) {
            throw new BadRequestHttpException();
        }

        $manager->addUpgrade($grid);
    }

    /**
     * Plan units.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function storeTraining(Grid $grid, Unit $unit, QueueManager $manager)
    {
        $this->authorize('friendly', $grid->planet);
        $this->authorize('building', [$grid->building, Building::TYPE_TRAINER]);

        if (! auth()->user()->hasUnit($unit)) {
            throw new BadRequestHttpException();
        }

        $manager->addTraining($grid, $unit, $this->quantity());
    }

    /**
     * Remove a planned item.
     *
     * @return mixed|\Illuminate\Http\Response
     */
    public function destroy(QueueItem $item, QueueManager $manager)
    {
        $this->authorize('friendly', $item->grid->planet);

        $manager->remove($item);
    }
}
