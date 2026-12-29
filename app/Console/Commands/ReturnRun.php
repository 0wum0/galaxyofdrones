<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\ReturnManager;
use Illuminate\Console\Command;

class ReturnRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'return:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Write to the players who have been away and who wanted it';

    /**
     * Execute the console command.
     */
    public function handle(ReturnManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Players reminded')
        );
    }
}
