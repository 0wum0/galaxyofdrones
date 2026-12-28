<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\ContractManager;
use Illuminate\Console\Command;

class ContractRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'contract:run {--limit=100}';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Refund the expired contracts';

    /**
     * Execute the console command.
     */
    public function handle(ContractManager $manager)
    {
        $count = $manager->run((int) $this->option('limit'));

        $this->info(
            $this->prependTimestamp("Expired contracts: {$count}")
        );
    }
}
