<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\StatisticManager;
use Illuminate\Console\Command;

class StatisticClear extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'statistic:clear';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Delete the old days of the players';

    /**
     * Execute the console command.
     */
    public function handle(StatisticManager $manager)
    {
        $manager->clear();

        $this->info(
            $this->prependTimestamp('Statistic cleared')
        );
    }
}
