<?php

namespace App\Console;

use App\Support\Universe;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [];

    /**
     * Bootstrap the application for artisan commands.
     *
     * @return void
     */
    public function bootstrap()
    {
        parent::bootstrap();

        if ($this->app->environment() != 'production') {
            $this->app->register(\Barryvdh\LaravelIdeHelper\IdeHelperServiceProvider::class);
        }
    }

    /**
     * Define the application's command schedule.
     *
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        if (! Universe::isSeason()) {
            // A restoration has to go on while the game is closed.
            $this->scheduleCommand($schedule, 'backup:run')->everyMinute()->evenInMaintenanceMode();
            $this->scheduleCommand($schedule, 'login:remind')->everyMinute();
            $this->scheduleCommand($schedule, 'moderation:run')->everyMinute();
            $this->scheduleCommand($schedule, 'announcement:run')->everyMinute();
            $this->scheduleCommand($schedule, 'officer:run')->everyMinute();
            $this->scheduleCommand($schedule, 'pass:run')->everyMinute();
            $this->scheduleCommand($schedule, 'referral:run')->everyMinute();
            $this->scheduleCommand($schedule, 'return:run')->everyFiveMinutes();
            $this->scheduleCommand($schedule, 'titan:run')->everyMinute();
            $this->scheduleCommand($schedule, 'tournament:run')->everyMinute();
            $this->scheduleCommand($schedule, 'beauty:run')->everyMinute();
            $this->scheduleCommand($schedule, 'vacation:run')->everyMinute();
            $this->scheduleCommand($schedule, 'war:run')->everyMinute();
            $this->scheduleCommand($schedule, 'watch:run')->everyFiveMinutes();
            $this->scheduleCommand($schedule, 'statistic:clear')->daily();
            $this->scheduleCommand($schedule, 'shop:run')->hourlyAt(23);
            $this->scheduleCommand($schedule, 'season:run')->everyMinute();
        }

        // The missions are as fast as the season.
        $hours = Universe::isSeason() ? max(1, (int) round(6 / Universe::season()->speed)) : 6;

        $this->scheduleCommand($schedule, 'game:tick')->everyMinute();
        $this->scheduleCommand($schedule, 'bot:run')->everyMinute();
        $this->scheduleCommand($schedule, 'enemy:run')->everyMinute();
        $this->scheduleCommand($schedule, 'invasion:run')->everyMinute();
        $this->scheduleCommand($schedule, 'galaxy:run')->everyMinute();
        $this->scheduleCommand($schedule, 'council:run')->everyMinute();
        $this->scheduleCommand($schedule, 'alliance:run')->everyMinute();
        $this->scheduleCommand($schedule, 'territory:run')->everyFiveMinutes();
        $this->scheduleCommand($schedule, 'espionage:run')->everyMinute();
        $this->scheduleCommand($schedule, 'market:run')->everyMinute();
        $this->scheduleCommand($schedule, 'contract:run')->everyMinute();
        $this->scheduleCommand($schedule, 'discovery:run')->everyMinute();
        $this->scheduleCommand($schedule, 'news:run')->everyMinute();
        $this->scheduleCommand($schedule, 'fairness:run')->everyFiveMinutes();
        $this->scheduleCommand($schedule, 'expedition:generate')->cron("0 */{$hours} * * *");
        $this->scheduleCommand($schedule, 'mission:generate')->cron("0 */{$hours} * * *");
        $this->scheduleCommand($schedule, 'rank:update')->hourly();
        // At the end, so it also has the messages of the other commands.
        $this->scheduleCommand($schedule, 'push:run')->everyMinute();
    }

    /**
     * Schedule a command in the same process, because many shared hosting
     * providers do not allow to start new ones.
     *
     * @param string $command
     *
     * @return \Illuminate\Console\Scheduling\CallbackEvent
     */
    protected function scheduleCommand(Schedule $schedule, $command)
    {
        return $schedule->call(function () use ($command) {
            $this->call($command);
        })->name($command);
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
