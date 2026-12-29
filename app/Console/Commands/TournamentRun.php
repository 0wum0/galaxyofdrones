<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\TournamentManager;
use Illuminate\Console\Command;

class TournamentRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'tournament:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Finish the tournament of the week and start the next one';

    /**
     * Execute the console command.
     */
    public function handle(TournamentManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Tournaments updated')
        );
    }
}
