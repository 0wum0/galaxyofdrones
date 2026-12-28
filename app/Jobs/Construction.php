<?php

namespace App\Jobs;

use App\Game\CompletionManager;
use App\Models\Construction as ConstructionModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class Construction implements ShouldQueue
{
    use Queueable;

    /**
     * The construction id.
     *
     * @var int
     */
    protected $constructionId;

    /**
     * Constructor.
     *
     * @param int $constructionId
     */
    public function __construct($constructionId)
    {
        $this->constructionId = $constructionId;
    }

    /**
     * Handle the job.
     *
     * @throws \Exception|\Throwable
     */
    public function handle(CompletionManager $manager)
    {
        $manager->finish(ConstructionModel::class, $this->constructionId);
    }
}
