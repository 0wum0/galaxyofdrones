<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\TerritoryManager;
use Illuminate\Console\Command;

class TerritoryRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'territory:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Count the planets of the alliances in the territories';

    /**
     * Execute the console command.
     */
    public function handle(TerritoryManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Territories updated')
        );
    }
}
