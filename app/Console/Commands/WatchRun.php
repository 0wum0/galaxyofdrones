<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\WatchManager;
use Illuminate\Console\Command;

class WatchRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'watch:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Look for players who cheat';

    /**
     * Execute the console command.
     */
    public function handle(WatchManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Players checked')
        );
    }
}
