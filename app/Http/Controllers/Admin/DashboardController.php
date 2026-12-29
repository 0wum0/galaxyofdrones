<?php

namespace App\Http\Controllers\Admin;

use App\Game\StatisticManager;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Web\LegalController;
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
    public function index(StatisticManager $statistics)
    {
        $now = Carbon::now();

        $stats = [
            ['Spieler', User::where('is_bot', false)->count(), 'fa-users', 'spieler', User::where('is_bot', false)->where('created_at', '>=', $now->copy()->subDays(7))->count().' neu in 7 Tagen'],
            ['Heute aktiv', User::where('last_login', '>=', $now->copy()->subDay())->count(), 'fa-user-clock', 'spieler', 'Anmeldungen in 24 Stunden'],
            ['Bots', User::where('is_bot', true)->count(), 'fa-robot', 'bots', User::where('is_bot', true)->where('is_enabled', true)->count().' spielen'],
            ['Besiedelte Planeten', Planet::whereNotNull('user_id')->count(), 'fa-globe-americas', 'planeten', 'von '.number_format(Planet::count(), 0, ',', '.')],
            ['Freie Startplaneten', Planet::starter()->count(), 'fa-seedling', 'planeten', 'für neue Spieler'],
            ['Flotten unterwegs', Movement::count(), 'fa-rocket', 'flotten', Movement::whereIn('type', [Movement::TYPE_ATTACK, Movement::TYPE_OCCUPY])->count().' Angriffe'],
            ['Bauten', Construction::count() + Upgrade::count(), 'fa-wrench', 'bauten', Training::count().' Produktionen, '.Research::count().' Forschungen'],
            ['Kämpfe', BattleLog::where('created_at', '>=', $now->copy()->subDay())->count(), 'fa-crosshairs', 'kampfberichte', 'in 24 Stunden'],
            ['Nachrichten', Message::where('created_at', '>=', $now->copy()->subDay())->count(), 'fa-envelope', 'nachrichten', 'in 24 Stunden'],
        ];

        return view('admin.dashboard', [
            'stats' => $stats,
            'charts' => [
                'Neue Spieler pro Tag' => $statistics->perDay($statistics->players(), static::DAYS),
                'Kämpfe pro Tag' => $statistics->perDay(BattleLog::query(), static::DAYS),
            ],
            'newUsers' => User::where('is_bot', false)->latest('id')->limit(6)->get(),
            'topUsers' => User::orderByDesc('experience')->limit(6)->withCount('planets')->get(),
            'status' => $this->status(),
        ]);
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
