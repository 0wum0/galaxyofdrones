<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\BeautyManager;
use Illuminate\Console\Command;

class BeautyRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'beauty:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Give the prizes to the most beautiful planets of the last week';

    /**
     * Execute the console command.
     */
    public function handle(BeautyManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Hearts counted')
        );
    }
}
