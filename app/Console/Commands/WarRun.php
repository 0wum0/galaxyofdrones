<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\WarManager;
use Illuminate\Console\Command;

class WarRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'war:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Start and finish the wars of the alliances';

    /**
     * Execute the console command.
     */
    public function handle(WarManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Wars checked')
        );
    }
}
