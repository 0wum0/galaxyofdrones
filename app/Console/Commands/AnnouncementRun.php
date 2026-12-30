<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\AnnouncementManager;
use Illuminate\Console\Command;

class AnnouncementRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'announcement:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Send the news by email';

    /**
     * Execute the console command.
     */
    public function handle(AnnouncementManager $manager)
    {
        $count = $manager->mail();

        $this->info(
            $this->prependTimestamp("{$count} mails sent")
        );
    }
}
