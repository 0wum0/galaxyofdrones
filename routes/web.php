<?php

use App\Http\Controllers\PictureController;
use App\Http\Controllers\Admin;
use App\Http\Controllers\Web\AccountController;
use App\Http\Controllers\Web\AndroidController;
use App\Http\Controllers\Web\AppleController;
use App\Http\Controllers\Web\AppController;
use App\Http\Controllers\Web\BattleShareController;
use App\Http\Controllers\Web\ForgotPasswordController;
use App\Http\Controllers\Web\GuideController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\LegalController;
use App\Http\Controllers\Web\LoginController;
use App\Http\Controllers\Web\RegisterController;
use App\Http\Controllers\Web\ResetPasswordController;
use App\Http\Controllers\Web\ReturnController;
use App\Http\Controllers\Web\ShopController;
use App\Http\Controllers\Web\StartController;
use App\Http\Controllers\Web\TwoFactorController;
use App\Http\Controllers\Web\VacationController;
use App\Http\Controllers\Web\VerificationController;

Route::group([
    'prefix' => 'start',
], function () {
    Route::post('/', [StartController::class, 'store'])
        ->name('start_store');

    Route::get('/', [StartController::class, 'index'])
        ->name('start');
});

Route::group([
    'prefix' => 'register',
], function () {
    Route::get('/', [RegisterController::class, 'showRegistrationForm'])
        ->name('register');

    Route::post('/', [RegisterController::class, 'register'])
        ->name('register');
});

Route::get('einladung/{username}', [RegisterController::class, 'invite'])
    ->name('invite');

Route::get('bild/{picture}.jpg', [PictureController::class, 'show'])
    ->name('picture')
    ->where('picture', 'own-[a-z0-9]{32}');

Route::get('schlacht/{token}', [BattleShareController::class, 'show'])
    ->name('battle_share');

Route::group([
    'prefix' => 'password',
], function () {
    Route::get('reset', [ForgotPasswordController::class, 'showLinkRequestForm'])
        ->name('password.request');

    Route::post('email', [ForgotPasswordController::class, 'sendResetLinkEmail'])
        ->name('password.email');

    Route::get('password/reset/{token}', [ResetPasswordController::class, 'showResetForm'])
        ->name('password.reset');

    Route::post('reset', [ResetPasswordController::class, 'reset'])
        ->name('password.update');
});

Route::group([
    'prefix' => 'email',
], function () {
    Route::get('verify', [VerificationController::class, 'show'])
        ->name('verification.notice');

    Route::get('verify/{id}/{hash}', [VerificationController::class, 'verify'])
        ->name('verification.verify');

    Route::post('resend', [VerificationController::class, 'resend'])
        ->name('verification.resend');

    Route::post('update', [VerificationController::class, 'update'])
        ->name('verification.update');
});

Route::group([
    'prefix' => 'login',
], function () {
    Route::get('/', [LoginController::class, 'showLoginForm'])
        ->name('login');

    Route::post('/', [LoginController::class, 'login'])
        ->name('login');
});

Route::get('login/code', [TwoFactorController::class, 'show'])
    ->name('two_factor');

Route::post('login/code', [TwoFactorController::class, 'login']);

Route::post('account/two-factor', [TwoFactorController::class, 'store'])
    ->name('two_factor_setting');

Route::put('account/two-factor', [TwoFactorController::class, 'update']);

Route::delete('account/two-factor', [TwoFactorController::class, 'destroy']);

Route::get('logout', [LoginController::class, 'logout'])
    ->name('logout');

Route::post('account/delete', [AccountController::class, 'destroy'])
    ->name('account_delete');

Route::get('urlaub', [VacationController::class, 'show'])
    ->name('vacation');

Route::post('urlaub', [VacationController::class, 'store'])
    ->name('vacation_start');

Route::delete('urlaub', [VacationController::class, 'destroy'])
    ->name('vacation_end');

Route::get('erinnerung/{user}', [ReturnController::class, 'show'])
    ->name('return_stop');

Route::post('erinnerung/{user}', [ReturnController::class, 'store']);

Route::get('impressum', [LegalController::class, 'imprint'])
    ->name('imprint');

Route::get('datenschutz', [LegalController::class, 'privacy'])
    ->name('privacy');

Route::get('konto-loeschen', [LegalController::class, 'deletion'])
    ->name('deletion');

Route::get('agb', [LegalController::class, 'terms'])
    ->name('terms');

Route::get('widerruf', [LegalController::class, 'withdrawal'])
    ->name('withdrawal');

Route::post('widerruf', [LegalController::class, 'withdraw'])
    ->middleware('throttle:5,1')
    ->name('withdraw');

Route::get('hilfe', [GuideController::class, 'index'])
    ->name('guide');

Route::get('hilfe/{slug}', [GuideController::class, 'show'])
    ->name('guide_area');

Route::get('sitemap.xml', [GuideController::class, 'sitemap'])
    ->name('sitemap');

Route::get('ads.txt', [ShopController::class, 'ads'])
    ->name('ads_txt');

Route::get('app-ads.txt', [ShopController::class, 'ads'])
    ->name('app_ads_txt');

Route::get('shop/zurueck/{token}', [ShopController::class, 'back'])
    ->name('shop_return');

Route::post('shop/meldung/{provider}', [ShopController::class, 'webhook'])
    ->name('shop_webhook');

Route::group([
    'prefix' => 'admin',
    'middleware' => ['auth', 'admin'],
], function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('admin');
    Route::get('online', [Admin\DashboardController::class, 'online'])->name('admin_online');

    Route::get('einstellungen', [Admin\SettingController::class, 'index'])->name('admin_settings');
    Route::post('einstellungen/texte', [Admin\SettingController::class, 'texts'])->name('admin_settings_texts');
    Route::post('einstellungen/testmail', [Admin\SettingController::class, 'mail'])->name('admin_settings_mail');
    Route::post('einstellungen/{group}', [Admin\SettingController::class, 'update'])->name('admin_settings_update');

    Route::get('auswertung', [Admin\StatisticController::class, 'index'])->name('admin_statistics');

    Route::post('galaxie', [Admin\DashboardController::class, 'universe'])->name('admin_universe');

    Route::get('werkzeuge', [Admin\ToolController::class, 'index'])->name('admin_tools');
    Route::get('werkzeuge/neuigkeiten', [Admin\AnnouncementController::class, 'index'])->name('admin_announcements');
    Route::get('werkzeuge/neuigkeiten/neu', [Admin\AnnouncementController::class, 'create'])->name('admin_announcements_create');
    Route::post('werkzeuge/neuigkeiten', [Admin\AnnouncementController::class, 'store'])->name('admin_announcements_store');
    Route::get('werkzeuge/neuigkeiten/{announcement}', [Admin\AnnouncementController::class, 'edit'])->name('admin_announcements_edit');
    Route::post('werkzeuge/neuigkeiten/{announcement}', [Admin\AnnouncementController::class, 'update'])->name('admin_announcements_update');
    Route::post('werkzeuge/neuigkeiten/{announcement}/vorschau', [Admin\AnnouncementController::class, 'preview'])->name('admin_announcements_preview');
    Route::post('werkzeuge/neuigkeiten/{announcement}/uebersetzen', [Admin\AnnouncementController::class, 'translate'])->name('admin_announcements_translate');
    Route::post('werkzeuge/neuigkeiten/{announcement}/veroeffentlichen', [Admin\AnnouncementController::class, 'publish'])->name('admin_announcements_publish');
    Route::post('werkzeuge/neuigkeiten/{announcement}/email', [Admin\AnnouncementController::class, 'mail'])->name('admin_announcements_mail');
    Route::post('werkzeuge/neuigkeiten/{announcement}/email-vorschau', [Admin\AnnouncementController::class, 'previewMail'])->name('admin_announcements_preview_mail');
    Route::delete('werkzeuge/neuigkeiten/{announcement}', [Admin\AnnouncementController::class, 'destroy'])->name('admin_announcements_destroy');
    Route::post('werkzeuge/nachricht', [Admin\ToolController::class, 'message'])->name('admin_tools_message');
    Route::post('werkzeuge/geschenk', [Admin\ToolController::class, 'gift'])->name('admin_tools_gift');
    Route::post('werkzeuge/{tool}', [Admin\ToolController::class, 'run'])->name('admin_tools_run');

    Route::get('konten', [Admin\AccountController::class, 'index'])->name('admin_accounts');
    Route::post('konten/{user}', [Admin\AccountController::class, 'update'])->name('admin_accounts_update');

    Route::get('meldungen', [Admin\ReportController::class, 'index'])->name('admin_reports');
    Route::post('meldungen/{user}', [Admin\ReportController::class, 'update'])->name('admin_reports_update');
    Route::post('meldungen/{user}/entsperren', [Admin\ReportController::class, 'release'])->name('admin_reports_release');

    Route::get('anticheat', [Admin\WatchController::class, 'index'])->name('admin_watch');
    Route::post('anticheat', [Admin\WatchController::class, 'run'])->name('admin_watch_run');
    Route::post('anticheat/{case}', [Admin\WatchController::class, 'update'])->name('admin_watch_update');

    Route::get('team', [Admin\TeamController::class, 'index'])->name('admin_team');
    Route::post('team', [Admin\TeamController::class, 'store'])->name('admin_team_store');
    Route::post('team/willkommen', [Admin\TeamController::class, 'welcome'])->name('admin_team_welcome');
    Route::delete('team/{user}', [Admin\TeamController::class, 'destroy'])->name('admin_team_destroy');

    Route::get('bekannt', [Admin\PromotionController::class, 'index'])->name('admin_promotion');
    Route::get('sicherung', [Admin\BackupController::class, 'index'])->name('admin_backups');
    Route::post('sicherung', [Admin\BackupController::class, 'store'])->name('admin_backups_store');
    Route::get('sicherung/{name}', [Admin\BackupController::class, 'show'])->name('admin_backups_show');
    Route::post('sicherung/{name}', [Admin\BackupController::class, 'restore'])->name('admin_backups_restore');
    Route::delete('sicherung/{name}', [Admin\BackupController::class, 'destroy'])->name('admin_backups_destroy');

    Route::get('bots', [Admin\BotController::class, 'index'])->name('admin_bots');
    Route::post('bots', [Admin\BotController::class, 'store'])->name('admin_bots_store');
    Route::post('bots/spielen', [Admin\BotController::class, 'run'])->name('admin_bots_run');
    Route::post('bots/{action}', [Admin\BotController::class, 'update'])->name('admin_bots_update');

    Route::get('{section}/suche', [Admin\SectionController::class, 'search'])->name('admin_search');
    Route::get('{section}/neu', [Admin\SectionController::class, 'create'])->name('admin_create');
    Route::get('{section}/{id}', [Admin\SectionController::class, 'edit'])->name('admin_edit')->whereNumber('id');
    Route::put('{section}/{id}', [Admin\SectionController::class, 'update'])->name('admin_update')->whereNumber('id');
    Route::delete('{section}/{id}', [Admin\SectionController::class, 'destroy'])->name('admin_destroy')->whereNumber('id');
    Route::post('{section}/{id}/abschliessen', [Admin\SectionController::class, 'finish'])->name('admin_finish')->whereNumber('id');
    Route::get('{section}', [Admin\SectionController::class, 'index'])->name('admin_index');
    Route::post('{section}', [Admin\SectionController::class, 'store'])->name('admin_store');
});

Route::get('manifest.webmanifest', [AppController::class, 'manifest'])
    ->name('app_manifest');

Route::get('android', [AndroidController::class, 'show'])
    ->name('android');

Route::get('android/files.json', [AndroidController::class, 'files'])
    ->name('android_files');

Route::get('.well-known/assetlinks.json', [AndroidController::class, 'links'])
    ->name('android_links');

Route::get('apple/app.css', [AppleController::class, 'styles'])
    ->withoutMiddleware('web')
    ->name('apple_styles');

Route::get('.well-known/apple-app-site-association', [AppleController::class, 'links'])
    ->name('apple_links');

Route::get('offline', [AppController::class, 'offline'])
    ->name('app_offline');

Route::get('/{vue?}', [HomeController::class, 'index'])
    ->name('home')
    ->where('vue', 'starmap');
