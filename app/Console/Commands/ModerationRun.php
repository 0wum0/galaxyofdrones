<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\ModerationManager;
use Illuminate\Console\Command;

class ModerationRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'moderation:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'End the blocks of the players';

    /**
     * Execute the console command.
     */
    public function handle(ModerationManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Blocks checked')
        );
    }
}
