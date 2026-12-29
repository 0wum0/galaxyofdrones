<?php

namespace App\Http\Controllers\Admin;

use App\Admin\Menu;
use App\Game\InsightManager;
use App\Game\PresenceManager;
use App\Game\StatisticManager;
use App\Game\TwoFactorManager;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\LegalController;
use App\Models\Alliance;
use App\Models\BattleLog;
use App\Models\Construction;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Report;
use App\Models\Research;
use App\Models\Season;
use App\Models\Training;
use App\Models\Upgrade;
use App\Models\User;
use App\Support\BackupManager;
use App\Support\Universe;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    const DAYS = 30;

    /**
     * Show the dashboard.
     */
    public function index(StatisticManager $statistics, InsightManager $insights, PresenceManager $presence, Request $request)
    {
        if (! Menu::isOwner()) {
            return view('admin.team-dashboard', ['todos' => Menu::counts(), 'online' => $presence->online()]);
        }

        $now = Carbon::now();
        $day = $now->copy()->subDay();
        $count = fn ($value) => number_format($value, 0, ',', '.');
        $time = fn ($minutes) => PresenceManager::text($minutes * 60);

        [$players, $new, $registrations, $total] = Universe::inMain(fn () => [
            $statistics->activePerDay(static::DAYS),
            $statistics->perDay($statistics->players(), static::DAYS),
            $statistics->registrations(7),
            $statistics->players()->count(),
        ]);

        $minutes = $insights->minutesPerDay(static::DAYS);
        $battles = $statistics->perDay(BattleLog::query(), static::DAYS);
        $today = $insights->today();

        return view('admin.dashboard', [
            'online' => $presence->online(),
            'hasTwoFactor' => app(TwoFactorManager::class)->isActive($request->user()->id),
            // title, value, icon, hint, the last days, address
            'stats' => [
                ['Heute gespielt', $count(end($players)), 'fa-user-clock', 'von '.$count($total).' Spielern', $players, route('admin_statistics')],
                ['Spielzeit heute', PresenceManager::text($today['seconds']), 'fa-hourglass-half', 'alle Spieler zusammen', $minutes, '#spielzeit'],
                ['Im Schnitt', PresenceManager::text($today['average']), 'fa-stopwatch', 'je Spieler heute', null, '#spielzeit'],
                ['Neue Spieler', $count($registrations[0]), 'fa-user-plus', "in 7 Tagen, davor {$registrations[1]}", $new, route('admin_index', 'spieler')],
                ['Kämpfe', $count(BattleLog::where('created_at', '>=', $day)->count()), 'fa-crosshairs', 'in 24 Stunden', $battles, route('admin_index', 'kampfberichte')],
            ],
            'todos' => Menu::counts(),
            'charts' => [
                ['Spieler', 'Verschiedene Spieler am Tag', $players, $count],
                ['Spielzeit', 'Zeit aller Spieler zusammen', $minutes, $time],
                ['Neue Spieler', 'Anmeldungen am Tag', $new, $count],
                ['Kämpfe', 'Schlachten am Tag', $battles, $count],
            ],
            'hours' => $insights->hours(),
            'donuts' => [
                ['Wann waren sie zuletzt da?', $insights->activity()],
                ['Womit wird gespielt?', $insights->devices()],
                ['Allianzen', $insights->alliances()],
                ['Pfade', $insights->paths()],
            ],
            'rankings' => ['Insgesamt' => $insights->ranking(), 'In 7 Tagen' => $insights->ranking(7)],
            'galaxy' => [
                ['Besiedelte Planeten', Planet::whereNotNull('user_id')->count(), 'fa-globe-americas', 'planeten', 'von '.$count(Planet::count())],
                ['Freie Startplaneten', Planet::starter()->count(), 'fa-seedling', 'planeten', 'für neue Spieler'],
                ['Flotten unterwegs', Movement::count(), 'fa-rocket', 'flotten', Movement::whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])->count().' Angriffe'],
                ['Bauten', Construction::count() + Upgrade::count(), 'fa-wrench', 'bauten', Training::count().' Produktionen, '.Research::count().' Forschungen'],
                ['Allianzen', Alliance::count(), 'fa-handshake', 'allianzen', User::whereNotNull('alliance_id')->count().' Mitglieder'],
                ['Nachrichten', Message::where('created_at', '>=', $day)->count(), 'fa-envelope', 'nachrichten', 'in 24 Stunden'],
                ['Bots', User::where('is_bot', true)->count(), 'fa-robot', 'bots', User::where('is_bot', true)->where('is_enabled', true)->count().' spielen'],
            ],
            'newUsers' => User::where('is_bot', false)->latest('id')->limit(6)->get(),
            'topUsers' => User::orderByDesc('experience')->limit(6)->withCount('planets')->get(),
            'status' => $this->status(),
        ]);
    }

    /**
     * Show who is playing now. The page asks for it again and again.
     */
    public function online(PresenceManager $presence)
    {
        return view('admin.online', ['online' => $presence->online()]);
    }

    /**
     * Change between the main game and the season.
     */
    public function universe(Request $request)
    {
        $isSeason = $request->cookies->get(Universe::ADMIN_COOKIE) !== Universe::SEASON && Season::running();

        return redirect()->route('admin')->withCookie(
            $isSeason ? cookie(Universe::ADMIN_COOKIE, Universe::SEASON, 1440) : cookie()->forget(Universe::ADMIN_COOKIE)
        );
    }

    /**
     * Get the state of the server.
     *
     * @return array
     */
    protected function status()
    {
        $cron = @filemtime(storage_path('app/cron-heartbeat'));
        $isRunning = $cron && $cron > time() - 180;
        $overdue = 0;

        foreach ([Construction::class, Upgrade::class, Training::class, Research::class, Movement::class] as $model) {
            $overdue += $model::where('ended_at', '<', Carbon::now()->subMinutes(10))->count();
        }

        $mailers = SettingController::MAILERS;
        $mailer = config('mail.default');

        $backup = app(BackupManager::class)->all()[0] ?? null;
        $reports = Universe::inMain(fn () => Report::whereNull('closed_at')->count());
        $isLegal = LegalController::isComplete();

        return [
            ['Cronjob', $isRunning, $cron
                ? 'zuletzt '.Carbon::createFromTimestamp($cron)->locale('de')->diffForHumans()
                : 'noch nie gelaufen'],
            ['Überfällige Vorgänge', $overdue === 0, $overdue === 0 ? 'keine' : "{$overdue} – Details im Fehlerprotokoll"],
            ['E-Mail-Versand', isset($mailers[$mailer]) && $mailer !== 'array', $mailers[$mailer] ?? $mailer],
            ['Offene Meldungen', $reports === 0, $reports ?: 'keine'],
            ['Letzte Sicherung', $backup && $backup['time']->gt(Carbon::now()->subHours(49)), $backup
                ? $backup['time']->locale('de')->diffForHumans()
                : 'noch keine'],
            ['Impressum und Datenschutz', $isLegal, $isLegal ? 'ausgefüllt' : 'fehlt noch – unter „Einstellungen“ ausfüllen'],
            ['Geschwindigkeit', true, config('app.speed').'×'],
            ['PHP', true, PHP_VERSION],
            ['Laravel', true, app()->version()],
        ];
    }
}
