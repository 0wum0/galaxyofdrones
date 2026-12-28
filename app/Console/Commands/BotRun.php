<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\BotManager;
use Illuminate\Console\Command;

class BotRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'bot:run {--limit=20}';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Let the bots play';

    /**
     * Execute the console command.
     */
    public function handle(BotManager $manager)
    {
        $count = $manager->run((int) $this->option('limit'));

        $this->info(
            $this->prependTimestamp("Turns of the bots: {$count}")
        );
    }
}
