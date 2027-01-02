<?php

use App\Game\RankManager;
use App\Http\Controllers\Api\AdviceController;
use App\Http\Controllers\Api\AllianceController;
use App\Http\Controllers\Api\AllianceHelpController;
use App\Http\Controllers\Api\AnnouncementController;
use App\Http\Controllers\Api\AwayController;
use App\Http\Controllers\Api\BattleLogController;
use App\Http\Controllers\Api\BattleShareController;
use App\Http\Controllers\Api\BeautyController;
use App\Http\Controllers\Api\BlockController;
use App\Http\Controllers\Api\BookmarkController;
use App\Http\Controllers\Api\CampaignController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\CommanderController;
use App\Http\Controllers\Api\ConstructionController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\DesignController;
use App\Http\Controllers\Api\DiscordController;
use App\Http\Controllers\Api\DiscoveryController;
use App\Http\Controllers\Api\EnemyController;
use App\Http\Controllers\Api\EspionageController;
use App\Http\Controllers\Api\ExpeditionController;
use App\Http\Controllers\Api\ExpeditionLogController;
use App\Http\Controllers\Api\FairnessController;
use App\Http\Controllers\Api\FleetController;
use App\Http\Controllers\Api\ForecastController;
use App\Http\Controllers\Api\ForumController;
use App\Http\Controllers\Api\FriendController;
use App\Http\Controllers\Api\LexiconController;
use App\Http\Controllers\Api\MarketController;
use App\Http\Controllers\Api\MessageController;
use App\Http\Controllers\Api\MissionController;
use App\Http\Controllers\Api\MissionLogController;
use App\Http\Controllers\Api\MonitorController;
use App\Http\Controllers\Api\MovementController;
use App\Http\Controllers\Api\NewsController;
use App\Http\Controllers\Api\OfficerController;
use App\Http\Controllers\Api\PassController;
use App\Http\Controllers\Api\PictureController;
use App\Http\Controllers\Api\PlanetController;
use App\Http\Controllers\Api\PlanetStyleController;
use App\Http\Controllers\Api\PresetController;
use App\Http\Controllers\Api\ProducerController;
use App\Http\Controllers\Api\ProgressController;
use App\Http\Controllers\Api\PushController;
use App\Http\Controllers\Api\QueueController;
use App\Http\Controllers\Api\RankController;
use App\Http\Controllers\Api\ReferralController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ResearchController;
use App\Http\Controllers\Api\ReturnController;
use App\Http\Controllers\Api\ScoutController;
use App\Http\Controllers\Api\SeasonController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\ShieldController;
use App\Http\Controllers\Api\PlayGamesController;
use App\Http\Controllers\Api\ShopController;
use App\Http\Controllers\Api\SkinController;
use App\Http\Controllers\Api\StarController;
use App\Http\Controllers\Api\StarmapController;
use App\Http\Controllers\Api\StatusController;
use App\Http\Controllers\Api\SyncController;
use App\Http\Controllers\Api\TaskController;
use App\Http\Controllers\Api\TeamController;
use App\Http\Controllers\Api\TechnologyController;
use App\Http\Controllers\Api\TerritoryController;
use App\Http\Controllers\Api\TicketController;
use App\Http\Controllers\Api\TournamentController;
use App\Http\Controllers\Api\TrainerController;
use App\Http\Controllers\Api\UpgradeController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\WearableController;
use App\Http\Controllers\Api\WearController;

Route::group([
    'prefix' => 'battle-log',
], function () {
    Route::get('/', [BattleLogController::class, 'index'])
        ->name('battle_log');

    Route::post('{id}/share', [BattleShareController::class, 'store'])
        ->name('battle_log_share');

    Route::delete('{id}/share', [BattleShareController::class, 'destroy'])
        ->name('battle_log_unshare');
});

Route::group([
    'prefix' => 'bookmark',
], function () {
    Route::get('/', [BookmarkController::class, 'index'])
        ->name('bookmark');

    Route::post('{star}', [BookmarkController::class, 'store'])
        ->name('bookmark_store')
        ->where('star', '\d+');

    Route::delete('{bookmark}', [BookmarkController::class, 'destroy'])
        ->name('bookmark_destroy')
        ->where('bookmark', '\d+');
});

Route::group([
    'prefix' => 'shield',
], function () {
    Route::get('/', [ShieldController::class, 'index'])
        ->name('shield');

    Route::post('{planet}', [ShieldController::class, 'store'])
        ->name('shield_store')
        ->where('planet', '\d+');
});

Route::group([
    'prefix' => 'monitor',
], function () {
    Route::get('/', [MonitorController::class, 'index'])
        ->name('monitor');

    Route::get('show', [MonitorController::class, 'show'])
        ->name('monitor_show');
});

Route::group([
    'prefix' => 'block',
], function () {
    Route::put('{user}', [BlockController::class, 'update'])
        ->name('block_update');
});

Route::put('return', [ReturnController::class, 'update'])
    ->name('return');

Route::get('away', [AwayController::class, 'index'])
    ->name('away');

Route::delete('away', [AwayController::class, 'destroy'])
    ->name('away_destroy');

Route::get('announcement', [AnnouncementController::class, 'index'])
    ->name('announcement');

Route::get('announcement/{id}', [AnnouncementController::class, 'show'])
    ->whereNumber('id')
    ->name('announcement_show');

Route::put('announcement/{id}', [AnnouncementController::class, 'update'])
    ->whereNumber('id')
    ->name('announcement_update');

Route::post('announcement/{id}/message', [AnnouncementController::class, 'message'])
    ->whereNumber('id')
    ->name('announcement_message');

Route::get('advice', [AdviceController::class, 'index'])
    ->name('advice');

Route::get('progress', [ProgressController::class, 'index'])
    ->name('progress');

Route::post('speedup/{type}/{id}', [ShopController::class, 'speedup'])
    ->name('speedup');

Route::get('play-games', [PlayGamesController::class, 'index'])
    ->name('play_games');

Route::group([
    'prefix' => 'shop',
], function () {
    Route::get('/', [ShopController::class, 'index'])
        ->name('shop');

    Route::post('/', [ShopController::class, 'buy'])
        ->name('shop_buy');

    Route::post('{store}', [ShopController::class, 'deliver'])
        ->whereIn('store', ['google', 'apple'])
        ->name('shop_deliver');

    Route::post('ad', [ShopController::class, 'startAd'])
        ->name('shop_ad');

    Route::post('ad/{token}/click', [ShopController::class, 'clickAd'])
        ->name('shop_ad_click');

    Route::post('ad/{token}', [ShopController::class, 'finishAd'])
        ->name('shop_ad_finish');
});

Route::group([
    'prefix' => 'referral',
], function () {
    Route::get('/', [ReferralController::class, 'index'])
        ->name('referral');

    Route::post('{id}', [ReferralController::class, 'claim'])
        ->name('referral_claim')
        ->whereNumber('id');
});

Route::get('lexicon', [LexiconController::class, 'index'])
    ->name('lexicon');

Route::post('report', [ReportController::class, 'store'])
    ->middleware('throttle:10,60,report')
    ->name('report');

Route::group([
    'prefix' => 'forum',
], function () {
    Route::get('/', [ForumController::class, 'index'])
        ->name('forum');

    Route::get('topic', [ForumController::class, 'topics'])
        ->name('forum_topics');

    Route::post('topic', [ForumController::class, 'store'])
        ->middleware('throttle:5,10,forum-topic')
        ->name('forum_store');

    Route::get('topic/{topic}', [ForumController::class, 'show'])
        ->name('forum_show')
        ->whereNumber('topic');

    Route::put('topic/{topic}', [ForumController::class, 'update'])
        ->name('forum_update')
        ->whereNumber('topic');

    Route::post('topic/{topic}', [ForumController::class, 'reply'])
        ->middleware('throttle:15,5,forum-post')
        ->name('forum_reply')
        ->whereNumber('topic');

    Route::put('post/{post}', [ForumController::class, 'edit'])
        ->name('forum_edit')
        ->whereNumber('post');

    Route::delete('post/{post}', [ForumController::class, 'destroy'])
        ->name('forum_destroy')
        ->whereNumber('post');

    Route::post('post/{post}/like', [ForumController::class, 'like'])
        ->name('forum_like')
        ->whereNumber('post');

    Route::post('read', [ForumController::class, 'read'])
        ->name('forum_read');

    Route::put('mute/{username}', [ForumController::class, 'mute'])
        ->name('forum_mute');
});

Route::group([
    'prefix' => 'ticket',
], function () {
    Route::get('/', [TicketController::class, 'index'])
        ->name('ticket');

    Route::post('/', [TicketController::class, 'store'])
        ->middleware('throttle:5,60,ticket')
        ->name('ticket_store');

    Route::get('team', [TicketController::class, 'team'])
        ->name('ticket_team');

    Route::get('{ticket}', [TicketController::class, 'show'])
        ->name('ticket_show')
        ->whereNumber('ticket');

    Route::get('{ticket}/picture/{message}', [TicketController::class, 'picture'])
        ->name('ticket_picture')
        ->whereNumber(['ticket', 'message']);

    Route::post('{ticket}', [TicketController::class, 'reply'])
        ->middleware('throttle:20,10,ticket-reply')
        ->name('ticket_reply')
        ->whereNumber('ticket');

    Route::put('{ticket}', [TicketController::class, 'update'])
        ->name('ticket_update')
        ->whereNumber('ticket');
});

Route::group([
    'prefix' => 'team',
], function () {
    Route::get('report', [TeamController::class, 'index'])
        ->name('team_report');

    Route::put('report/{username}', [TeamController::class, 'update'])
        ->name('team_report_update');

    Route::get('watch', [TeamController::class, 'watch'])
        ->name('team_watch');

    Route::put('watch/{case}', [TeamController::class, 'decide'])
        ->name('team_watch_update')
        ->whereNumber('case');
});

Route::post('picture', [PictureController::class, 'avatar'])
    ->name('picture')
    ->middleware('throttle:10,10,picture');

Route::delete('picture/user/{username}', [PictureController::class, 'resetAvatar'])
    ->name('picture_reset_avatar');

Route::delete('picture/alliance/{alliance}', [PictureController::class, 'resetLogo'])
    ->name('picture_reset_logo')
    ->whereNumber('alliance');

Route::group([
    'prefix' => 'message',
], function () {
    Route::get('conversation', [ConversationController::class, 'index'])
        ->name('message_conversations');

    Route::post('read', [MessageController::class, 'read'])
        ->name('message_read');

    Route::get('/', [MessageController::class, 'index'])
        ->name('message');

    Route::post('/', [MessageController::class, 'store'])
        ->middleware('throttle:20,1,message')
        ->name('message_store');

    Route::get('recipient', [ConversationController::class, 'recipients'])
        ->name('message_recipient');

    Route::get('conversation/{user}', [ConversationController::class, 'show'])
        ->name('message_conversation');
});

Route::group([
    'prefix' => 'construction',
], function () {
    Route::get('{grid}', [ConstructionController::class, 'index'])
        ->name('construction')
        ->where('grid', '\d+');

    Route::post('{grid}/{building}', [ConstructionController::class, 'store'])
        ->name('construction_store')
        ->where('grid', '\d+')
        ->where('building', '\d+');

    Route::delete('{grid}', [ConstructionController::class, 'destroy'])
        ->name('construction_destroy')
        ->where('grid', '\d+');
});

Route::group([
    'prefix' => 'planet',
], function () {
    Route::get('/', [PlanetController::class, 'index'])
        ->name('planet');

    Route::get('all/{user}', [PlanetController::class, 'all'])
        ->name('planet_all');

    Route::get('capital', [PlanetController::class, 'capital'])
        ->name('planet_capital');

    Route::get('empire', [PlanetController::class, 'empire'])
        ->name('planet_empire');

    Route::get('{planet}', [PlanetController::class, 'show'])
        ->name('planet_show')
        ->where('planet', '\d+');

    Route::get('{planet}/visit', [PlanetController::class, 'visit'])
        ->name('planet_visit')
        ->whereNumber('planet');

    Route::get('{planet}/style', [PlanetStyleController::class, 'index'])
        ->name('planet_style')
        ->whereNumber('planet');

    Route::put('{planet}/focus/{type}', [PlanetStyleController::class, 'updateFocus'])
        ->name('planet_focus_update')
        ->whereNumber('planet')
        ->whereAlpha('type');

    Route::put('{planet}/decor/{slot}/{type?}', [PlanetStyleController::class, 'updateDecor'])
        ->name('planet_decor_update')
        ->whereNumber('planet')
        ->whereAlpha('slot')
        ->where('type', '[a-z0-9-]+');

    Route::post('{planet}/decor/{slot}/{type}', [PlanetStyleController::class, 'storeDecor'])
        ->name('planet_decor_store')
        ->whereNumber('planet')
        ->whereAlpha(['slot', 'type']);

    Route::put('name', [PlanetController::class, 'updateName'])
        ->name('planet_name_update');

    Route::delete('demolish/{grid}', [PlanetController::class, 'demolish'])
        ->name('planet_demolish')
        ->where('grid', '\d+');
});

Route::group([
    'prefix' => 'research',
], function () {
    Route::get('/', [ResearchController::class, 'index'])
        ->name('research');

    Route::post('/resource', [ResearchController::class, 'storeResource'])
        ->name('research_resource_store');

    Route::post('{unit}', [ResearchController::class, 'storeUnit'])
        ->name('research_unit_store')
        ->where('unit', '\d+');

    Route::delete('/resource', [ResearchController::class, 'destroyResource'])
        ->name('research_resource_destroy');

    Route::delete('{unit}', [ResearchController::class, 'destroyUnit'])
        ->name('research_unit_destroy')
        ->where('unit', '\d+');
});

Route::group([
    'prefix' => 'star',
], function () {
    Route::get('{star}', [StarController::class, 'show'])
        ->name('star_show')
        ->where('star', '\d+');
});

Route::group([
    'prefix' => 'starmap',
], function () {
    Route::get('objects', [StarmapController::class, 'objects'])
        ->name('starmap_objects');

    Route::get('geo-json/{zoom}/{bounds}', [StarmapController::class, 'geoJson'])
        ->name('starmap_geo_json')
        ->where('zoom', '\d')
        ->where('bounds', '[-0-9\.,]+');
});

Route::group([
    'prefix' => 'expedition',
], function () {
    Route::get('/', [ExpeditionController::class, 'index'])
        ->name('expedition');

    Route::post('{expedition}', [ExpeditionController::class, 'store'])
        ->name('expedition_store')
        ->where('expedition', '\d+');
});

Route::group([
    'prefix' => 'expedition-log',
], function () {
    Route::get('/', [ExpeditionLogController::class, 'index'])
        ->name('expedition_log');
});

Route::group([
    'prefix' => 'mission',
], function () {
    Route::get('/', [MissionController::class, 'index'])
        ->name('mission');

    Route::post('{mission}', [MissionController::class, 'store'])
        ->name('mission_store')
        ->where('mission', '\d+');
});

Route::group([
    'prefix' => 'mission-log',
], function () {
    Route::get('/', [MissionLogController::class, 'index'])
        ->name('mission_log');
});

Route::group([
    'prefix' => 'movement',
], function () {
    Route::get('origins/{planet}', [MovementController::class, 'origins'])
        ->name('movement_origins')
        ->whereNumber('planet');

    Route::post('preset', [PresetController::class, 'store'])->name('preset_store');
    Route::delete('preset/{id}', [PresetController::class, 'destroy'])->name('preset_destroy')->whereNumber('id');

    Route::post('scout/{planet}', [MovementController::class, 'storeScout'])
        ->name('movement_scout_store')
        ->where('planet', '\d+');

    Route::get('attack/{planet}/forecast', [ForecastController::class, 'show'])
        ->name('movement_forecast')
        ->where('planet', '\d+');

    Route::post('attack/{planet}', [MovementController::class, 'storeAttack'])
        ->name('movement_attack_store')
        ->where('planet', '\d+');

    Route::post('occupy/{planet}', [MovementController::class, 'storeOccupy'])
        ->name('movement_occupy_store')
        ->where('planet', '\d+');

    Route::post('support/{planet}', [MovementController::class, 'storeSupport'])
        ->name('movement_support_store')
        ->where('planet', '\d+');

    Route::post('transport/{planet}', [MovementController::class, 'storeTransport'])
        ->name('movement_transport_store')
        ->where('planet', '\d+');

    Route::post('trade/{grid}', [MovementController::class, 'storeTrade'])
        ->name('movement_trade_store')
        ->where('grid', '\d+');

    Route::post('patrol/{grid}', [MovementController::class, 'storePatrol'])
        ->name('movement_patrol_store')
        ->where('grid', '\d+');
});

Route::group([
    'prefix' => 'upgrade',
], function () {
    Route::get('{grid}', [UpgradeController::class, 'index'])
        ->name('upgrade')
        ->where('grid', '\d+');

    Route::get('all', [UpgradeController::class, 'indexAll'])
        ->name('upgrade_all');

    Route::post('{grid}', [UpgradeController::class, 'store'])
        ->name('upgrade_store')
        ->where('grid', '\d+');

    Route::post('{grid}/star', [UpgradeController::class, 'storeStar'])
        ->name('upgrade_store_star')
        ->whereNumber('grid');

    Route::post('all', [UpgradeController::class, 'storeAll'])
        ->name('upgrade_store_all');

    Route::delete('{grid}', [UpgradeController::class, 'destroy'])
        ->name('upgrade_destroy')
        ->where('grid', '\d+');
});

Route::group([
    'prefix' => 'queue',
], function () {
    Route::post('{grid}', [QueueController::class, 'storeUpgrade'])
        ->name('queue_upgrade_store')
        ->where('grid', '\d+');

    Route::post('{grid}/{unit}', [QueueController::class, 'storeTraining'])
        ->name('queue_training_store')
        ->where('grid', '\d+')
        ->where('unit', '\d+');

    Route::delete('{item}', [QueueController::class, 'destroy'])
        ->name('queue_destroy')
        ->where('item', '\d+');
});

Route::group([
    'prefix' => 'producer',
], function () {
    Route::get('{grid}', [ProducerController::class, 'index'])
        ->name('producer')
        ->where('grid', '\d+');

    Route::post('{grid}/{resource}', [ProducerController::class, 'store'])
        ->name('producer_store')
        ->where('grid', '\d+')
        ->where('resource', '\d+');
});

Route::get('scout/{grid}', [ScoutController::class, 'index'])
    ->name('scout')
    ->where('grid', '\d+');

Route::group([
    'prefix' => 'trainer',
], function () {
    Route::get('{grid}', [TrainerController::class, 'index'])
        ->name('trainer')
        ->where('grid', '\d+');

    Route::post('{grid}/{unit}', [TrainerController::class, 'store'])
        ->name('trainer_store')
        ->where('grid', '\d+')
        ->where('unit', '\d+');

    Route::delete('{grid}', [TrainerController::class, 'destroy'])
        ->name('trainer_destroy')
        ->where('grid', '\d+');
});

Route::group([
    'prefix' => 'friend',
], function () {
    Route::get('/', [FriendController::class, 'index'])->name('friend');
    Route::get('search', [FriendController::class, 'search'])->name('friend_search');
    Route::get('planets', [FriendController::class, 'planets'])->name('friend_planets');
    Route::post('gift/{id?}', [FriendController::class, 'gift'])->name('friend_gift')->whereNumber('id');
    Route::put('gift', [FriendController::class, 'open'])->name('friend_gift_open');
    Route::post('/', [FriendController::class, 'store'])->name('friend_store');
    Route::put('{id}', [FriendController::class, 'update'])->name('friend_update')->whereNumber('id');
    Route::delete('{id}', [FriendController::class, 'destroy'])->name('friend_destroy')->whereNumber('id');
});

Route::prefix('territory')->group(function () {
    Route::get('/', [TerritoryController::class, 'index'])->name('territory');
    Route::put('/', [TerritoryController::class, 'update'])->name('territory_update');
    Route::get('{x}/{y}', [TerritoryController::class, 'show'])->name('territory_show')->whereNumber(['x', 'y']);
});

Route::prefix('pass')->group(function () {
    Route::get('/', [PassController::class, 'index'])->name('pass');
    Route::post('/', [PassController::class, 'store'])->name('pass_store');
    Route::post('claim', [PassController::class, 'claim'])->name('pass_claim');
});

Route::group([
    'prefix' => 'beauty',
], function () {
    Route::get('/', [BeautyController::class, 'index'])->name('beauty');
    Route::post('{planet}', [BeautyController::class, 'toggle'])->name('beauty_toggle')->whereNumber('planet');
});

Route::group([
    'prefix' => 'tournament',
], function () {
    Route::get('/', [TournamentController::class, 'index'])->name('tournament');
    Route::post('claim', [TournamentController::class, 'claim'])->name('tournament_claim');
});

Route::group([
    'prefix' => 'rank',
], function () {
    Route::get('{board}', [RankController::class, 'index'])
        ->name('rank')
        ->whereIn('board', array_keys(RankManager::BOARDS));
});

Route::group([
    'prefix' => 'user',
], function () {
    Route::get('/', [UserController::class, 'index'])
        ->name('user');

    Route::get('capital', [UserController::class, 'capital'])
        ->name('user_capital');

    Route::get('{user}', [UserController::class, 'show'])
        ->name('user_show');

    Route::put('/', [UserController::class, 'update'])
        ->name('user_update');

    Route::put('capital/{planet}', [UserController::class, 'updateCapital'])
        ->name('user_capital_update')
        ->where('planet', '\d+');

    Route::put('current/{planet}', [UserController::class, 'updateCurrent'])
        ->name('user_current_update')
        ->where('planet', '\d+');
});

Route::put('setting', [SettingController::class, 'update'])
    ->name('setting_update');

Route::get('status', [StatusController::class, 'index'])
    ->name('status');

Route::get('sync', [SyncController::class, 'index'])
    ->name('sync');

Route::group([
    'prefix' => 'task',
], function () {
    Route::get('/', [TaskController::class, 'index'])
        ->name('task');

    Route::post('tutorial', [TaskController::class, 'claimTutorial'])
        ->name('task_tutorial');

    Route::post('tour', [TaskController::class, 'finishTour'])
        ->name('task_tour');

    Route::post('menu', [TaskController::class, 'seeMenu'])
        ->name('task_menu');

    Route::post('menu/open', [TaskController::class, 'openMenu'])
        ->name('task_menu_open');

    Route::post('login', [TaskController::class, 'claimLogin'])
        ->name('task_login');

    Route::post('achievement/{type}', [TaskController::class, 'claimAchievement'])
        ->name('task_achievement')
        ->where('type', '[a-z]+');

    Route::put('title', [TaskController::class, 'updateTitle'])
        ->name('task_title');

    Route::post('daily/{id}', [TaskController::class, 'claimDaily'])
        ->name('task_daily')
        ->where('id', '\d+');
});

Route::group([
    'prefix' => 'campaign',
], function () {
    Route::get('/', [CampaignController::class, 'index'])
        ->name('campaign');

    Route::post('/', [CampaignController::class, 'begin'])
        ->name('campaign_begin');

    Route::post('claim', [CampaignController::class, 'claim'])
        ->name('campaign_claim');

    Route::post('boss', [CampaignController::class, 'summon'])
        ->name('campaign_summon');
});

Route::group([
    'prefix' => 'enemy',
], function () {
    Route::get('/', [EnemyController::class, 'index'])
        ->name('enemy');

    Route::post('boss', [EnemyController::class, 'summon'])
        ->name('enemy_summon')
        ->middleware('throttle:20,1,enemy');
});

Route::group([
    'prefix' => 'alliance',
], function () {
    Route::get('/', [AllianceController::class, 'index'])
        ->name('alliance');

    Route::get('own', [AllianceController::class, 'own'])
        ->name('alliance_own');

    Route::get('message', [AllianceController::class, 'messages'])
        ->name('alliance_message');

    Route::post('message', [AllianceController::class, 'write'])
        ->name('alliance_message_store')
        ->middleware('throttle:20,1,alliance-message');

    Route::get('works', [AllianceController::class, 'works'])
        ->name('alliance_works');

    Route::get('council', [AllianceController::class, 'council'])
        ->name('alliance_council');

    Route::get('war', [AllianceController::class, 'war'])
        ->name('alliance_war');

    Route::get('aid', [AllianceHelpController::class, 'aid'])
        ->name('alliance_aid');

    Route::get('defense', [AllianceHelpController::class, 'defense'])
        ->name('alliance_defense');

    Route::get('defense/{planet}', [AllianceHelpController::class, 'hangars'])
        ->name('alliance_defense_hangars')
        ->whereNumber('planet');

    Route::post('logo', [PictureController::class, 'logo'])
        ->name('alliance_logo')
        ->middleware('throttle:10,10,picture');

    Route::group([
        'middleware' => 'throttle:60,1,alliance',
    ], function () {
        Route::post('works', [AllianceController::class, 'donate'])
            ->name('alliance_donate');

        Route::post('council', [AllianceController::class, 'vote'])
            ->name('alliance_vote');

        Route::post('aid/energy', [AllianceHelpController::class, 'send'])
            ->name('alliance_aid_send');

        Route::post('aid/bank', [AllianceHelpController::class, 'deposit'])
            ->name('alliance_aid_deposit');

        Route::post('aid/payout', [AllianceHelpController::class, 'payout'])
            ->name('alliance_aid_payout');

        Route::post('aid/alert', [AllianceHelpController::class, 'alert'])
            ->name('alliance_aid_alert');

        Route::post('aid/wish', [AllianceHelpController::class, 'wish'])
            ->name('alliance_aid_wish');

        Route::delete('aid/wish', [AllianceHelpController::class, 'unwish'])
            ->name('alliance_aid_unwish');

        Route::put('aid/notice', [AllianceHelpController::class, 'notice'])
            ->name('alliance_aid_notice');

        Route::post('aid/circular', [AllianceHelpController::class, 'circular'])
            ->name('alliance_aid_circular');

        Route::post('defense/{planet}', [AllianceHelpController::class, 'station'])
            ->name('alliance_defense_station')
            ->whereNumber('planet');

        Route::delete('defense/{fleet}', [AllianceHelpController::class, 'recall'])
            ->name('alliance_defense_recall')
            ->whereNumber('fleet');

        Route::post('defense/{planet}/shield', [AllianceHelpController::class, 'shield'])
            ->name('alliance_defense_shield')
            ->whereNumber('planet');

        Route::post('defense/{movement}/call', [AllianceHelpController::class, 'call'])
            ->name('alliance_defense_call')
            ->whereNumber('movement');

        Route::post('{alliance}/war', [AllianceController::class, 'declareWar'])
            ->name('alliance_war_store')
            ->where('alliance', '\d+');

        Route::delete('war', [AllianceController::class, 'surrender'])
            ->name('alliance_war_destroy');

        Route::post('/', [AllianceController::class, 'store'])
            ->name('alliance_store');

        Route::put('/', [AllianceController::class, 'update'])
            ->name('alliance_update');

        Route::delete('/', [AllianceController::class, 'destroy'])
            ->name('alliance_destroy');

        Route::post('leave', [AllianceController::class, 'leave'])
            ->name('alliance_leave');

        Route::post('invite', [AllianceController::class, 'invite'])
            ->name('alliance_invite');

        Route::post('request/{id}', [AllianceController::class, 'accept'])
            ->name('alliance_request_accept')
            ->where('id', '\d+');

        Route::delete('request/{id}', [AllianceController::class, 'reject'])
            ->name('alliance_request_reject')
            ->where('id', '\d+');

        Route::put('member/{username}', [AllianceController::class, 'changeRole'])
            ->name('alliance_member_update');

        Route::delete('member/{username}', [AllianceController::class, 'kick'])
            ->name('alliance_member_destroy');

        Route::post('{alliance}/join', [AllianceController::class, 'join'])
            ->name('alliance_join')
            ->where('alliance', '\d+');

        Route::delete('{alliance}/join', [AllianceController::class, 'decline'])
            ->name('alliance_decline')
            ->where('alliance', '\d+');
    });
});

Route::group([
    'prefix' => 'market',
], function () {
    Route::get('/', [MarketController::class, 'index'])
        ->name('market');

    Route::group([
        'middleware' => 'throttle:30,1,market',
    ], function () {
        Route::post('/', [MarketController::class, 'store'])
            ->name('market_store');

        Route::post('{offer}/buy', [MarketController::class, 'buy'])
            ->name('market_buy')
            ->where('offer', '\d+');

        Route::delete('{offer}', [MarketController::class, 'destroy'])
            ->name('market_destroy')
            ->where('offer', '\d+');
    });
});

Route::prefix('chat')->group(function () {
    Route::delete('global/{id}', [ChatController::class, 'destroy'])->name('chat_destroy')->whereNumber('id');
    Route::get('battle/{token}', [ChatController::class, 'battle'])->name('chat_battle')->whereAlphaNumeric('token');
    Route::get('{channel}', [ChatController::class, 'index'])->name('chat')->whereAlpha('channel');
    Route::post('{channel}', [ChatController::class, 'store'])->name('chat_store')->whereAlpha('channel')->middleware('throttle:12,1,chat');
    Route::post('{channel}/{id}/react', [ChatController::class, 'react'])->name('chat_react')
        ->whereAlpha('channel')->whereNumber('id')->middleware('throttle:40,1,chat-react');
    Route::post('{channel}/{id}/translate', [ChatController::class, 'translate'])->name('chat_translate')
        ->whereAlpha('channel')->whereNumber('id')->middleware('throttle:15,1,chat-translate');
});

Route::prefix('officer')->group(function () {
    Route::get('/', [OfficerController::class, 'index'])->name('officer');
    Route::post('{type}', [OfficerController::class, 'store'])->name('officer_store')->whereAlpha('type');
    Route::put('{type}', [OfficerController::class, 'update'])->name('officer_update')->whereAlpha('type');
});

Route::prefix('skin')->group(function () {
    Route::get('/', [SkinController::class, 'index'])->name('skin');
    Route::put('{slot}/{type?}', [SkinController::class, 'update'])->name('skin_update')->whereAlpha(['slot', 'type']);
    Route::post('{slot}/{type}', [SkinController::class, 'store'])->name('skin_store')->whereAlpha(['slot', 'type']);
});

Route::prefix('commander')->group(function () {
    Route::get('/', [CommanderController::class, 'index'])->name('commander');
    Route::post('{type}', [CommanderController::class, 'store'])->name('commander_store')->whereAlpha('type');
    Route::post('{type}/train', [CommanderController::class, 'train'])->name('commander_train')->whereAlpha('type');
});

Route::prefix('design')->group(function () {
    Route::get('/', [DesignController::class, 'index'])
        ->name('design');

    Route::middleware('throttle:30,1,design')->put('{unit}', [DesignController::class, 'update'])
        ->name('design_update')
        ->where('unit', '\d+');
});

Route::prefix('season')->group(function () {
    Route::get('/', [SeasonController::class, 'index'])
        ->name('season');

    Route::middleware('throttle:20,1,season')->group(function () {
        Route::post('join', [SeasonController::class, 'join'])
            ->name('season_join');

        Route::post('leave', [SeasonController::class, 'leave'])
            ->name('season_leave');
    });
});

Route::prefix('espionage')->group(function () {
    Route::get('/', [EspionageController::class, 'index'])
        ->name('espionage');

    Route::middleware('throttle:60,1,espionage')->group(function () {
        Route::post('sweep', [EspionageController::class, 'sweep'])
            ->name('espionage_sweep');

        Route::post('post/{post}/check', [EspionageController::class, 'check'])
            ->name('espionage_check')
            ->where('post', '\d+');

        Route::delete('post/{post}', [EspionageController::class, 'destroy'])
            ->name('espionage_destroy')
            ->where('post', '\d+');

        Route::post('found/{post}', [EspionageController::class, 'respond'])
            ->name('espionage_respond')
            ->where('post', '\d+');
    });
});

Route::prefix('technology')->group(function () {
    Route::get('/', [TechnologyController::class, 'index'])
        ->name('technology');

    Route::delete('/', [TechnologyController::class, 'destroy'])
        ->name('technology_destroy');

    Route::put('path', [TechnologyController::class, 'updatePath'])
        ->name('technology_path');

    Route::post('{type}', [TechnologyController::class, 'store'])
        ->name('technology_store')
        ->where('type', '[a-z]+');
});

Route::prefix('news')->group(function () {
    Route::get('/', [NewsController::class, 'index'])
        ->name('news');

    Route::get('fame', [NewsController::class, 'fame'])
        ->name('news_fame');
});

Route::prefix('fleet')->group(function () {
    Route::get('/', [FleetController::class, 'index'])
        ->name('fleet');

    Route::get('guard/{planet}', [FleetController::class, 'hangars'])
        ->name('fleet_hangars')
        ->whereNumber('planet');

    Route::middleware('throttle:30,1,fleet')->group(function () {
        Route::post('guard/{planet}', [FleetController::class, 'guard'])
            ->name('fleet_guard')
            ->whereNumber('planet');

        Route::delete('guard/{fleet}', [FleetController::class, 'recall'])
            ->name('fleet_recall')
            ->whereNumber('fleet');

        Route::post('{fleet}/call', [FleetController::class, 'call'])
            ->name('fleet_call')
            ->whereNumber('fleet');
    });

    Route::get('{fleet}', [FleetController::class, 'show'])
        ->name('fleet_show')
        ->where('fleet', '\d+');

    Route::middleware('throttle:30,1,fleet')->post('{fleet}', [FleetController::class, 'store'])
        ->name('fleet_store')
        ->where('fleet', '\d+');
});

Route::prefix('contract')->group(function () {
    Route::get('/', [ContractController::class, 'index'])
        ->name('contract');

    Route::middleware('throttle:30,1,contract')->group(function () {
        Route::post('/', [ContractController::class, 'store'])
            ->name('contract_store');

        Route::post('{contract}/deliver', [ContractController::class, 'deliver'])
            ->name('contract_deliver')
            ->where('contract', '\d+');

        Route::delete('{contract}', [ContractController::class, 'destroy'])
            ->name('contract_destroy')
            ->where('contract', '\d+');
    });
});

Route::get('fairness', [FairnessController::class, 'index'])
    ->name('fairness');

Route::prefix('push')->group(function () {
    Route::put('/', [PushController::class, 'update'])
        ->name('push');

    Route::post('test', [PushController::class, 'test'])
        ->name('push_test');

    Route::delete('/', [PushController::class, 'destroy'])
        ->name('push_destroy');
});

Route::prefix('discord')->group(function () {
    Route::get('/', [DiscordController::class, 'index'])
        ->name('discord');

    Route::put('/', [DiscordController::class, 'update'])
        ->name('discord_update');

    Route::delete('/', [DiscordController::class, 'destroy'])
        ->name('discord_destroy');
});

Route::group([
    'prefix' => 'discovery',
], function () {
    Route::get('/', [DiscoveryController::class, 'index'])
        ->name('discovery');

    Route::get('{kind}/{discovery}', [DiscoveryController::class, 'show'])
        ->name('discovery_show')
        ->where('kind', 'sector|wormhole|wreck|core|works|moon')
        ->where('discovery', '\d+');

    Route::middleware('throttle:30,1,discovery')->post('wreck/{wreck}', [DiscoveryController::class, 'store'])
        ->name('discovery_store')
        ->where('wreck', '\d+');

    Route::middleware('throttle:30,1,discovery')->post('works/{structure}', [DiscoveryController::class, 'storeWorks'])
        ->name('discovery_works_store')
        ->where('structure', '\d+');

    Route::middleware('throttle:30,1,discovery')->delete('works/{structure}', [DiscoveryController::class, 'recall'])
        ->name('discovery_works_recall')
        ->where('structure', '\d+');

    Route::middleware('throttle:30,1,discovery')->post('moon/{moon}', [DiscoveryController::class, 'storeMoon'])
        ->name('discovery_moon_store')
        ->where('moon', '\d+');

    Route::middleware('throttle:30,1,discovery')->post('moon/{moon}/{building}', [DiscoveryController::class, 'buildMoon'])
        ->name('discovery_moon_build')
        ->where('moon', '\d+')
        ->where('building', implode('|', array_keys(App\Game\MoonManager::BUILDINGS)));

    Route::middleware('throttle:30,1,discovery')->delete('moon/{moon}/guards', [DiscoveryController::class, 'recallMoon'])
        ->name('discovery_moon_recall')
        ->where('moon', '\d+');

    Route::middleware('throttle:30,1,discovery')->delete('moon/{moon}', [DiscoveryController::class, 'leaveMoon'])
        ->name('discovery_moon_leave')
        ->where('moon', '\d+');
});

Route::group([
    'prefix' => 'wearable',
], function () {
    Route::get('/', [WearableController::class, 'index'])->name('wearable');
    Route::get('code', [WearableController::class, 'show'])->name('wearable_code');
    Route::post('/', [WearableController::class, 'store'])->name('wearable_store');
    Route::delete('{id}', [WearableController::class, 'destroy'])->name('wearable_destroy')->whereNumber('id');
});

// The key of a smartwatch only opens these routes.
Route::group([
    'prefix' => 'wear',
], function () {
    Route::post('code', [WearController::class, 'code'])->name('wear_code');
    Route::post('token', [WearController::class, 'token'])->name('wear_token');
    Route::delete('device', [WearController::class, 'destroy'])->name('wear_destroy');
    Route::put('push', [WearController::class, 'push'])->name('wear_push');
    Route::get('state', [WearController::class, 'index'])->name('wear_state');
    Route::get('planet/{planet}', [WearController::class, 'planet'])->name('wear_planet')->whereNumber('planet');

    Route::get('threat/{fleet}', [WearController::class, 'threat'])->name('wear_threat')->whereNumber('fleet');
    Route::post('threat/{fleet}/defend', [WearController::class, 'defend'])->name('wear_defend')->whereNumber('fleet');
    Route::post('threat/{fleet}/save', [WearController::class, 'save'])->name('wear_save')->whereNumber('fleet');
    Route::post('threat/{fleet}/call', [FleetController::class, 'call'])->name('wear_call')->whereNumber('fleet');
    Route::post('rescue/{rescue}', [WearController::class, 'comeBack'])->name('wear_rescue')->whereNumber('rescue');
    Route::post('shield/{planet}', [ShieldController::class, 'store'])->name('wear_shield')->whereNumber('planet');

    Route::post('login', [TaskController::class, 'claimLogin'])->name('wear_login');
    Route::post('daily/{id}', [TaskController::class, 'claimDaily'])->name('wear_daily')->whereNumber('id');
    Route::post('mission/{mission}', [MissionController::class, 'store'])->name('wear_mission')->whereNumber('mission');
    Route::post('expedition/{expedition}', [ExpeditionController::class, 'store'])->name('wear_expedition')->whereNumber('expedition');
    Route::post('officer/{type}', [OfficerController::class, 'store'])->name('wear_officer');
    Route::post('upgrade/{grid}', [UpgradeController::class, 'store'])->name('wear_upgrade')->whereNumber('grid');
    Route::post('speedup/{type}/{id}', [ShopController::class, 'speedup'])->name('wear_speedup');

    Route::get('battle', [WearController::class, 'battles'])->name('wear_battles');
    Route::get('yard', [WearController::class, 'yards'])->name('wear_yards');
    Route::get('yard/{grid}', [WearController::class, 'yard'])->name('wear_yard')->whereNumber('grid');
    Route::post('yard/{grid}/{unit}', [TrainerController::class, 'store'])->name('wear_train')->whereNumber(['grid', 'unit']);
    Route::post('queue/{grid}/{unit}', [QueueController::class, 'storeTraining'])->name('wear_queue')->whereNumber(['grid', 'unit']);
    Route::get('technology', [WearController::class, 'technologies'])->name('wear_technologies');
    Route::post('technology/{type}', [TechnologyController::class, 'store'])->name('wear_technology');
    Route::get('alliance', [AllianceController::class, 'messages'])->name('wear_alliance');
    Route::post('alliance', [AllianceController::class, 'write'])->name('wear_alliance_message');

    Route::get('conversation', [ConversationController::class, 'index'])->name('wear_conversations');
    Route::get('conversation/{user}', [ConversationController::class, 'show'])->name('wear_conversation');
    Route::post('message', [MessageController::class, 'store'])->name('wear_message');
});
