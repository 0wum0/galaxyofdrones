<?php

namespace App\Jobs;

use App\Game\CompletionManager;
use App\Models\Research as ResearchModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class Research implements ShouldQueue
{
    use Queueable;

    /**
     * The research id.
     *
     * @var int
     */
    protected $researchId;

    /**
     * Constructor.
     *
     * @param int $researchId
     */
    public function __construct($researchId)
    {
        $this->researchId = $researchId;
    }

    /**
     * Handle the job.
     *
     * @throws \Exception|\Throwable
     */
    public function handle(CompletionManager $manager)
    {
        $manager->finish(ResearchModel::class, $this->researchId);
    }
}
