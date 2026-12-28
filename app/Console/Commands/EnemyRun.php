<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\EnemyManager;
use Illuminate\Console\Command;

class EnemyRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'enemy:run {--limit=100}';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Remove the old enemies and create new pirates';

    /**
     * Execute the console command.
     */
    public function handle(EnemyManager $manager)
    {
        $count = $manager->run((int) $this->option('limit'));

        $this->info(
            $this->prependTimestamp("New pirates: {$count}")
        );
    }
}
