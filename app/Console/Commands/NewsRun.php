<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\DiscordManager;
use App\Game\NewsManager;
use Illuminate\Console\Command;

class NewsRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'news:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Update the newspaper and send the messages for Discord';

    /**
     * Execute the console command.
     */
    public function handle(NewsManager $manager, DiscordManager $discordManager)
    {
        $manager->run();
        $discordManager->run();

        $this->info(
            $this->prependTimestamp('News updated')
        );
    }
}
