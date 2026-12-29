<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\PassManager;
use Illuminate\Console\Command;

class PassRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'pass:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Finish the galaxy pass and start the next one';

    /**
     * Execute the console command.
     */
    public function handle(PassManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Passes updated')
        );
    }
}
