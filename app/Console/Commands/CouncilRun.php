<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\CouncilManager;
use Illuminate\Console\Command;

class CouncilRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'council:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Count the votes of the council and start the next session';

    /**
     * Execute the console command.
     */
    public function handle(CouncilManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Done')
        );
    }
}
