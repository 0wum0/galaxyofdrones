<?php

namespace App\Jobs;

use App\Game\CompletionManager;
use App\Models\Movement as MovementModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class Move implements ShouldQueue
{
    use Queueable;

    /**
     * The movement id.
     *
     * @var int
     */
    protected $movementId;

    /**
     * Constructor.
     *
     * @param int $movementId
     */
    public function __construct($movementId)
    {
        $this->movementId = $movementId;
    }

    /**
     * Handle the job.
     *
     * @throws \Exception|\Throwable
     */
    public function handle(CompletionManager $manager)
    {
        $manager->finish(MovementModel::class, $this->movementId);
    }
}
