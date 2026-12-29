<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\TitanManager;
use Illuminate\Console\Command;

class TitanRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'titan:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Start and finish the evening with the titan';

    /**
     * Execute the console command.
     */
    public function handle(TitanManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Titans updated')
        );
    }
}
