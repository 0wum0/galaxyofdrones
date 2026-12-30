<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\ShopManager;
use Illuminate\Console\Command;

class ShopRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'shop:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Ask Google Play for returned payments';

    /**
     * Execute the console command.
     */
    public function handle(ShopManager $manager)
    {
        $manager->checkRefunds();

        $this->info(
            $this->prependTimestamp('Shop checked')
        );
    }
}
