<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\EspionageManager;
use Illuminate\Console\Command;

class EspionageRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'espionage:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Send the reports of the listening posts';

    /**
     * Execute the console command.
     */
    public function handle(EspionageManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Done')
        );
    }
}
