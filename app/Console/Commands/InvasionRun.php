<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\InvasionManager;
use Illuminate\Console\Command;

class InvasionRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'invasion:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Start and finish the invasions of the swarm';

    /**
     * Execute the console command.
     */
    public function handle(InvasionManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Done')
        );
    }
}
