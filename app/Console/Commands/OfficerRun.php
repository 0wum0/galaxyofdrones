<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\OfficerManager;
use Illuminate\Console\Command;

class OfficerRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'officer:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Let the officers of the players work';

    /**
     * Execute the console command.
     */
    public function handle(OfficerManager $manager)
    {
        $count = $manager->run();

        $this->info(
            $this->prependTimestamp("Officers worked for {$count} players")
        );
    }
}
