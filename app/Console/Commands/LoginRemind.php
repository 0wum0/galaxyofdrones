<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\LoginBonusManager;
use Illuminate\Console\Command;

class LoginRemind extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'login:remind';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Remind the players of the daily reward';

    /**
     * Execute the console command.
     */
    public function handle(LoginBonusManager $manager)
    {
        $manager->remind();

        $this->info(
            $this->prependTimestamp('Players reminded')
        );
    }
}
