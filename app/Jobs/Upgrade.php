<?php

namespace App\Jobs;

use App\Game\CompletionManager;
use App\Models\Upgrade as UpgradeModel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

class Upgrade implements ShouldQueue
{
    use Queueable;

    /**
     * The upgrade id.
     *
     * @var int
     */
    protected $upgradeId;

    /**
     * Constructor.
     *
     * @param int $upgradeId
     */
    public function __construct($upgradeId)
    {
        $this->upgradeId = $upgradeId;
    }

    /**
     * Handle the job.
     *
     * @throws \Exception|\Throwable
     */
    public function handle(CompletionManager $manager)
    {
        $manager->finish(UpgradeModel::class, $this->upgradeId);
    }
}
