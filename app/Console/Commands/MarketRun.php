<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\MarketManager;
use Illuminate\Console\Command;

class MarketRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'market:run {--limit=100}';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Give the goods of the expired offers back';

    /**
     * Execute the console command.
     */
    public function handle(MarketManager $manager)
    {
        $count = $manager->run((int) $this->option('limit'));

        $this->info(
            $this->prependTimestamp("Expired offers: {$count}")
        );
    }
}
