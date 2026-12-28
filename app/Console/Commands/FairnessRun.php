<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\FairnessManager;
use Illuminate\Console\Command;

class FairnessRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'fairness:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Update the upkeep of the fleets and the bounties';

    /**
     * Execute the console command.
     */
    public function handle(FairnessManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Fairness updated')
        );
    }
}
