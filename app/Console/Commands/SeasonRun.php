<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\SeasonManager;
use Illuminate\Console\Command;

class SeasonRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'season:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Start, check and finish the seasons';

    /**
     * Execute the console command.
     */
    public function handle(SeasonManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('The seasons are up to date.')
        );
    }
}
