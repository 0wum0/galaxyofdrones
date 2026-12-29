<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\AidManager;
use App\Game\StationManager;
use Illuminate\Console\Command;

class AllianceRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'alliance:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Send the fleets home and forget the old gifts of the alliances';

    /**
     * Execute the console command.
     */
    public function handle(StationManager $manager, AidManager $aidManager)
    {
        $manager->run();
        $aidManager->run();

        $this->info(
            $this->prependTimestamp('Alliances checked')
        );
    }
}
