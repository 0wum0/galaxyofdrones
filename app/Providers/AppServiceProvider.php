<?php

namespace App\Providers;

use App\Battle\Simulator;
use App\Contracts\Battle\Simulator as SimulatorContract;
use App\Contracts\Starmap\Generator as GeneratorContract;
use App\Contracts\Starmap\NameGenerator as NameGeneratorContract;
use App\Contracts\Starmap\Renderer as RendererContract;
use App\Database\MySqlConnector;
use App\Game\BattleManager;
use App\Game\CompletionManager;
use App\Game\ConstructionManager;
use App\Game\CouncilManager;
use App\Game\DesignManager;
use App\Game\DiscoveryManager;
use App\Game\EspionageManager;
use App\Game\EventManager;
use App\Game\FriendManager;
use App\Game\InvasionManager;
use App\Game\MegastructureManager;
use App\Game\ExpeditionManager;
use App\Game\MissionManager;
use App\Game\MovementManager;
use App\Game\ResearchManager;
use App\Game\SeasonManager;
use App\Game\SensorManager;
use App\Game\ShieldManager;
use App\Game\MoonManager;
use App\Game\SiegeManager;
use App\Game\StateManager;
use App\Game\StorageManager;
use App\Game\TrainingManager;
use App\Game\UpgradeManager;
use App\Mail\Letter;
use App\Mail\PhpMailTransport;
use App\Notifications\Channels\MailChannel;
use App\Starmap\Generator;
use App\Starmap\NameGenerator;
use App\Starmap\Renderer;
use App\Support\FlashManager;
use App\Support\GameConfig;
use App\Support\SettingManager;
use App\Support\Translator;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Channels\MailChannel as BaseMailChannel;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        GameConfig::apply();

        Mail::extend('phpmail', function () {
            return new PhpMailTransport();
        });

        VerifyEmail::toMailUsing(fn ($user, $url) => Letter::message(trans('messages.letter.verify_subject'), [
            'image' => 'mail-welcome',
            'kicker' => setting('title'),
            'title' => trans('messages.letter.verify_title', ['name' => $user->username]),
            'lines' => [trans('messages.letter.verify_text')],
            'button' => [trans('messages.letter.verify_button'), $url],
            'notes' => [trans('messages.letter.verify_note'), trans('messages.letter.link', ['url' => $url])],
        ]));

        ResetPassword::toMailUsing(function ($user, $token) {
            $url = url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false));

            return Letter::message(trans('messages.letter.reset_subject'), [
                'image' => 'mail-key',
                'kicker' => trans('messages.letter.kicker_account'),
                'title' => trans('messages.letter.reset_title', ['name' => $user->username]),
                'lines' => [trans('messages.letter.reset_text', ['count' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire')])],
                'button' => [trans('messages.letter.reset_button'), $url],
                'notes' => [trans('messages.letter.reset_note'), trans('messages.letter.link', ['url' => $url])],
            ]);
        });

        Paginator::useBootstrap();

        if (Str::startsWith(config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        // The cronjob has no request, so its links need the address of the configuration.
        if ($this->app->runningInConsole()) {
            URL::forceRootUrl(config('app.url'));
        }
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Passport only protects the api of the game, there is no OAuth server.
        Passport::ignoreRoutes();

        $this->app->extend('translator', function ($translator) {
            $own = new Translator($translator->getLoader(), $translator->getLocale());
            $own->setFallback($translator->getFallback());

            return $own;
        });

        // The key files are outside of the public path. Their permissions are
        // often changed by an upload and must not stop the game.
        Passport::$validateKeyPermissions = false;

        $this->app->singleton(GeneratorContract::class, Generator::class);
        $this->app->singleton(NameGeneratorContract::class, NameGenerator::class);
        $this->app->singleton(RendererContract::class, Renderer::class);
        $this->app->singleton(SimulatorContract::class, Simulator::class);

        $this->app->bind('db.connector.mysql', MySqlConnector::class);
        $this->app->bind(BaseMailChannel::class, MailChannel::class);

        $this->app->singleton(BattleManager::class);
        $this->app->singleton(CompletionManager::class);
        $this->app->singleton(ConstructionManager::class);
        $this->app->singleton(CouncilManager::class);
        $this->app->singleton(DesignManager::class);
        $this->app->singleton(DiscoveryManager::class);
        $this->app->singleton(EspionageManager::class);
        $this->app->singleton(InvasionManager::class);
        $this->app->singleton(MegastructureManager::class);
        $this->app->singleton(EventManager::class);
        $this->app->singleton(ExpeditionManager::class);
        $this->app->singleton(FlashManager::class);
        $this->app->singleton(FriendManager::class);
        $this->app->singleton(MissionManager::class);
        $this->app->singleton(MovementManager::class);
        $this->app->singleton(ResearchManager::class);
        $this->app->singleton(SeasonManager::class);
        $this->app->singleton(SensorManager::class);
        $this->app->singleton(SettingManager::class);
        $this->app->singleton(ShieldManager::class);
        $this->app->singleton(MoonManager::class);
        $this->app->singleton(SiegeManager::class);
        $this->app->singleton(StateManager::class);
        $this->app->singleton(StorageManager::class);
        $this->app->singleton(TrainingManager::class);
        $this->app->singleton(UpgradeManager::class);
    }
}
