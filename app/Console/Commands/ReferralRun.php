<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\ReferralManager;
use Illuminate\Console\Command;

class ReferralRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'referral:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Tell the players about the invited friends';

    /**
     * Execute the console command.
     */
    public function handle(ReferralManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Invitations checked')
        );
    }
}
