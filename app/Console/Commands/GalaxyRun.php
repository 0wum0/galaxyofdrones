<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\EventManager;
use Illuminate\Console\Command;

class GalaxyRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'galaxy:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Start and finish the events of the galaxy';

    /**
     * Execute the console command.
     */
    public function handle(EventManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Events updated')
        );
    }
}
