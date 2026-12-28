<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\PushManager;
use App\Support\WebPush;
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
    public function handle(PushManager $manager, WebPush $webPush)
    {
        // The players should not have to wait for the key.
        rescue(fn () => $webPush->publicKey());

        $manager->run();

        $this->info(
            $this->prependTimestamp('Push messages sent')
        );
    }
}
