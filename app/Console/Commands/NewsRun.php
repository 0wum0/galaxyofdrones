<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\DiscordManager;
use App\Game\NewsManager;
use App\Game\StoryManager;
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
    protected $description = 'Update the newspaper, send the messages for Discord and write the battle stories';

    /**
     * Execute the console command.
     */
    public function handle(NewsManager $manager, DiscordManager $discordManager, StoryManager $storyManager)
    {
        $manager->run();
        $discordManager->run();
        $storyManager->run();

        $this->info(
            $this->prependTimestamp('News updated')
        );
    }
}
