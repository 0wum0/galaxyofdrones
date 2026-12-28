<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\PushManager;
use Illuminate\Console\Command;

class PushRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'push:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Send the push messages to the devices of the players';

    /**
     * Execute the console command.
     */
    public function handle(PushManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Push messages sent')
        );
    }
}
