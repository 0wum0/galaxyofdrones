<?php

namespace App\Jobs;

use App\Game\CompletionManager;
use App\Models\Training as TrainingModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class Train implements ShouldQueue
{
    use Queueable;

    /**
     * The training id.
     *
     * @var int
     */
    protected $trainingId;

    /**
     * Constructor.
     *
     * @param int $trainingId
     */
    public function __construct($trainingId)
    {
        $this->trainingId = $trainingId;
    }

    /**
     * Handle the job.
     *
     * @throws \Exception|\Throwable
     */
    public function handle(CompletionManager $manager)
    {
        $manager->finish(TrainingModel::class, $this->trainingId);
    }
}
