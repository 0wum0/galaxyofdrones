<?php

namespace App\Console\Commands;

use App\Console\Behaviors\PrependTimestamp;
use App\Game\VacationManager;
use Illuminate\Console\Command;

class VacationRun extends Command
{
    use PrependTimestamp;

    /**
     * {@inheritdoc}
     */
    protected $signature = 'vacation:run';

    /**
     * {@inheritdoc}
     */
    protected $description = 'Remind the players of the end of their vacation';

    /**
     * Execute the console command.
     */
    public function handle(VacationManager $manager)
    {
        $manager->run();

        $this->info(
            $this->prependTimestamp('Vacations checked')
        );
    }
}
