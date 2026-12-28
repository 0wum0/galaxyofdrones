<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\DiscoveryManager;
use Illuminate\Console\Command;

class DiscoveryRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'discovery:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Create sectors, wormholes and wrecks';

    /**
     * Execute the console command.
     */
    public function handle(DiscoveryManager $manager)
    {
        $count = $manager->run();

        $this->info(
            $this->prependTimestamp("New discoveries: {$count}")
        );
    }
}
