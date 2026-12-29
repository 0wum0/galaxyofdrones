<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\AdManager;
use App\Game\AwayManager;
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
    public function handle(StatisticManager $manager, AwayManager $awayManager, AdManager $adManager)
    {
        $manager->clear();
        $awayManager->clearOld();
        $adManager->clearOld();

        $this->info(
            $this->prependTimestamp('Statistic cleared')
        );
    }
}
