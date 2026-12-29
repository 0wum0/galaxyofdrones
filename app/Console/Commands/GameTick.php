<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\CompletionManager;
use App\Game\QueueManager;
use Illuminate\Console\Command;

class GameTick extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'game:tick {--limit=1000}';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Finish the expired constructions, upgrades, trainings, researches and movements';

    /**
     * Execute the console command.
     */
    public function handle(CompletionManager $manager, QueueManager $queueManager)
    {
        $count = $manager->finishExpired((int) $this->option('limit'));
        $queueManager->run();

        $this->info(
            $this->prependTimestamp("Finished items: {$count}")
        );
    }
}
