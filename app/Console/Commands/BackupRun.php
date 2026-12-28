<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Support\BackupManager;
use Illuminate\Console\Command;

class BackupRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'backup:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Make the daily backup and restore a wanted one';

    /**
     * Execute the console command.
     */
    public function handle(BackupManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Backups checked')
        );
    }
}
