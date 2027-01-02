<?php

namespace Tests\Feature\Api;

use App\Game\AchievementManager;
use App\Game\AllianceManager;
use App\Game\CouncilManager;
use App\Game\DesignManager;
use App\Game\DiscordManager;
use App\Game\EventManager;
use App\Game\MegastructureManager;
use App\Game\MovementManager;
use App\Game\NewsManager;
use App\Game\TechnologyManager;
use App\Models\BattleLog;
use App\Models\DiscordMessage;
use App\Models\GalaxyEvent;
use App\Models\MarketSale;
use App\Models\Movement;
use App\Models\News;
use App\Models\Population;
use App\Models\Resource;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class NewsTest extends AdminTestCase
{
    const WEBHOOK = 'https://discord.com/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz-ABCDEFGHIJ_0123456789';

    protected $other;
    protected $fighter;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        $this->freezeSecond();

        $this->other = $this->start(User::factory()->create(['username' => 'gegner']), 2000);
        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->first();

        Passport::actingAs($this->player->fresh());
    }

    protected function connect(User $user, array $types)
    {
        $user->update(['discord_webhook' => static::WEBHOOK, 'discord_types' => $types]);
    }

    protected function fight($attackers, $defenders, $type = Movement::TYPE_ATTACK)
    {
        Population::updateOrCreate(['planet_id' => $this->other->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => $defenders]);

        $movement = Movement::create([
            'user_id' => $this->player->id, 'start_id' => $this->player->capital_id, 'end_id' => $this->other->capital_id,
            'type' => $type, 'ended_at' => now(),
        ]);
        $movement->units()->attach($this->fighter->id, ['quantity' => $attackers]);

        app(MovementManager::class)->finish($movement->fresh());
    }

    public function testBattles()
    {
        $this->getJson('/api/news')->assertOk()->assertJsonPath('is_enabled', true)->assertJsonCount(0, 'data');
        $this->getJson('/api/news/fame')->assertOk()->assertJsonCount(0, 'battles');

        $this->fight(5, 5);
        $this->assertSame(0, News::count());

        $this->fight(1000, 500);
        $news = News::sole();
        $this->assertSame('record', $news->type);
        $this->assertSame('spieler-zwei', $news->data['winner']);

        $this->fight(300, 100);
        $this->assertSame('battle', News::orderByDesc('id')->first()->type);

        $this->getJson('/api/news')->assertJsonCount(2, 'data')->assertJsonPath('data.0.type', 'battle');
        $this->getJson('/api/sync')->assertOk()->assertJsonPath('news', News::max('id'));

        Cache::flush();
        $this->artisan('rank:update');
        $fame = $this->getJson('/api/news/fame')->assertOk()->assertJsonCount(3, 'battles')
            ->assertJsonPath('battles.0.attacker', 'spieler-zwei')->assertJsonPath('battles.0.has_attacker_won', true)->json();
        $this->assertGreaterThan($fame['battles'][1]['value'], $fame['battles'][0]['value']);
        $this->assertSame(
            (int) DB::table('battle_log_unit')->where('battle_log_id', $fame['battles'][0]['id'])->sum('losses'), $fame['battles'][0]['losses']
        );
        $this->assertSame(['level', 'battle'], array_values(array_intersect(array_column($fame['records'], 'type'), ['level', 'battle'])));

        // Bots have to fight harder for an article.
        User::whereKey([$this->player->id, $this->other->id])->toBase()->update(['is_bot' => true]);
        $this->fight(300, 100);
        $this->assertSame(2, News::count());

        // Nothing is written if the newspaper is disabled.
        User::whereKey($this->player->id)->toBase()->update(['is_bot' => false]);
        config()->set('game.news.is_enabled', false);
        $this->fight(1000, 500);
        $this->assertSame(2, News::count());
        $this->getJson('/api/news')->assertJsonPath('is_enabled', false);
    }

    public function testArticles()
    {
        $this->player->update(['energy' => 100000]);
        app(AllianceManager::class)->create($this->player, ['name' => 'Rot {{ 7*7 }} <b>', 'tag' => 'ROT', 'is_open' => true]);
        GalaxyEvent::create(['type' => 'mining', 'bonus' => 50, 'starts_at' => now(), 'ended_at' => now()->addHour()]);
        app(EventManager::class)->run();
        app(EventManager::class)->run();

        $manager = app(NewsManager::class);
        $manager->title($this->player, 'planet', 3);
        $manager->path($this->player, 'trader');
        $log = BattleLog::factory()->create([
            'start_id' => $this->player->capital_id, 'end_id' => $this->other->capital_id,
            'attacker_id' => $this->player->id, 'defender_id' => $this->other->id, 'type' => BattleLog::TYPE_OCCUPY,
        ]);
        $manager->battle($log, true);

        $this->assertSame(['alliance', 'event', 'title', 'path', 'conquest'], News::orderBy('id')->pluck('type')->all());

        foreach (['record', 'boss', 'price_up', 'price_down', 'battle'] as $type) {
            $manager->write($type, 'news-battle', array_fill_keys([
                'attacker', 'defender', 'winner', 'loser', 'planet', 'losses', 'alliance', 'boss', 'level', 'count', 'item', 'percent',
            ], 1234));
        }

        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach (News::all() as $news) {
                $this->assertDoesNotMatchRegularExpression('/messages\.|:[a-z]/', $news->title.' '.$news->body);
                $this->assertFileExists(resource_path("images/art/{$news->image}.jpg"));
            }
        }

        // The start page must not run the name of an alliance as code.
        News::where('type', '!=', 'alliance')->delete();
        auth()->guard('web')->logout();
        $this->app['auth']->forgetGuards();
        $html = $this->get('/login')->assertOk()->assertSee('Rot {{ 7*7 }} <b>')->getContent();
        $this->assertMatchesRegularExpression('/<div class="card news-public" v-pre>/', $html);

        config()->set('game.news.is_public', false);
        $this->get('/login')->assertOk()->assertDontSee('news-public');
    }

    public function testPrices()
    {
        $manager = app(NewsManager::class);

        foreach ([[36, 10], [2, 14]] as [$hours, $price]) {
            foreach (range(1, 3) as $i) {
                $manager->sale('resource', 1, 100, $price * 100);
                MarketSale::orderByDesc('id')->first()->forceFill(['created_at' => Carbon::now()->subHours($hours)])->save();
            }
        }

        $old = News::create(['type' => 'path', 'image' => 'path-trader', 'data' => []]);
        $old->forceFill(['created_at' => Carbon::now()->subDays(61)])->save();

        $this->artisan('news:run')->assertExitCode(0);
        $this->artisan('news:run')->assertExitCode(0);

        $news = News::sole();
        $this->assertSame('price_up', $news->type);
        $this->assertSame(['item' => [Resource::find(1)->name['en']], 'percent' => 40], $news->data);

        $this->travel(5)->days();
        $this->artisan('news:run');
        $this->assertSame(0, MarketSale::count());
    }

    public function testDiscordSettings()
    {
        $this->getJson('/api/discord')->assertOk()->assertExactJson(['is_connected' => false, 'types' => ['attack', 'research', 'market', 'offer']]);

        foreach ([
            '', 'http://discord.com/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz', 'https://localhost/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz',
            'https://discord.com@example.com/api/webhooks/123456789012345678/abcdefghijklmnopqrstuvwxyz', static::WEBHOOK."\n/x", static::WEBHOOK.'/../../x',
        ] as $url) {
            $this->putJson('/api/discord', ['webhook' => $url, 'types' => []])->assertStatus(422)->assertJsonValidationErrors('webhook');
        }

        $this->putJson('/api/discord', ['webhook' => static::WEBHOOK, 'types' => ['spam']])->assertStatus(422);

        $response = $this->putJson('/api/discord', ['webhook' => static::WEBHOOK, 'types' => ['attack']])->assertOk()
            ->assertExactJson(['is_connected' => true, 'types' => ['attack']]);
        $this->assertStringNotContainsString('webhooks', $response->getContent());
        $this->assertStringNotContainsString('discord.com', User::whereKey($this->player->id)->toBase()->value('discord_webhook'));
        $this->assertSame(static::WEBHOOK, $this->player->fresh()->discord_webhook);
        $this->assertArrayNotHasKey('discord_webhook', $this->player->fresh()->toArray());
        $this->assertSame(1, DiscordMessage::count());

        $this->putJson('/api/discord', ['webhook' => '', 'types' => []])->assertOk()->assertExactJson(['is_connected' => true, 'types' => []]);
        $this->assertSame(1, DiscordMessage::count());

        $this->deleteJson('/api/discord')->assertOk()->assertJsonPath('is_connected', false);
        $this->assertSame(0, DiscordMessage::count());
    }

    public function testDiscordMessages()
    {
        $manager = app(DiscordManager::class);

        $manager->notify($this->player, 'attack', 'x');
        $this->assertSame(0, DiscordMessage::count());

        $this->connect($this->player, ['research']);
        $manager->notify($this->player, 'attack', 'x');
        $this->assertSame(0, DiscordMessage::count());

        app(TechnologyManager::class);
        $manager->notify($this->player, 'research', '[böse](http://x.y) **', '@everyone');

        Http::fake(['discord.com/*' => Http::sequence()->push('', 500)->push('', 429)->push('', 204)->push('', 404)]);

        $this->artisan('news:run');
        $this->assertSame(1, DiscordMessage::sole()->attempts);
        $this->artisan('news:run');
        $this->assertSame(1, DiscordMessage::sole()->attempts);
        $this->artisan('news:run');
        $this->assertSame(0, DiscordMessage::count());

        Http::assertSent(fn ($request) => $request->url() === static::WEBHOOK
            && $request['allowed_mentions'] === ['parse' => []]
            && $request['embeds'][0]['title'] === '\[böse\]\(http://x.y\) \*\*');

        // The webhook does not exist anymore.
        $manager->notify($this->player, 'research', 'x');
        $manager->notify($this->player, 'research', 'y');
        $this->artisan('news:run');
        $this->assertSame(0, DiscordMessage::count());
        $this->assertFalse($this->player->fresh()->hasDiscord());
        Http::assertSentCount(4);

        // A broken address must not stop the game.
        User::whereKey($this->player->id)->toBase()->update(['discord_webhook' => 'broken']);
        $manager->notify($this->player->fresh(), 'research', 'x');
        $this->artisan('news:run')->assertExitCode(0);
        $this->assertSame(0, DiscordMessage::count());
    }

    public function testDiscordAttack()
    {
        $this->connect($this->other, ['attack']);
        Population::create(['planet_id' => $this->player->capital_id, 'unit_id' => $this->fighter->id, 'quantity' => 10]);

        $this->postJson("/api/movement/attack/{$this->other->capital_id}", ['quantity' => [$this->fighter->id => 5]])->assertOk();

        $message = DiscordMessage::sole();
        $this->assertSame($this->other->id, $message->user_id);
        $this->assertStringContainsString($this->other->capital->display_name, $message->content);
    }

    public function testDiscordOfTheGame()
    {
        $file = storage_path('framework/testing/news-config.json');
        @unlink($file);
        config()->set('game.config_file', $file);
        $this->actingAs($this->admin, 'web');

        $values = [
            'game__news__is_enabled' => '1', 'game__news__is_public' => '1', 'game__news__min_losses' => '10',
            'game__news__keep_days' => '30', 'game__news__is_discord_enabled' => '1',
        ];

        $this->post('/admin/einstellungen/zeitung', $values + ['game__news__discord_url' => 'https://example.com/x'])
            ->assertSessionHasErrors('game__news__discord_url');
        $this->post('/admin/einstellungen/zeitung', $values + ['game__news__discord_url' => static::WEBHOOK])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('discord.com', file_get_contents($file));
        $this->assertSame(static::WEBHOOK, Crypt::decryptString(json_decode(file_get_contents($file), true)['game.news.discord_url']));
        $this->get('/admin/einstellungen')->assertOk()->assertDontSee('webhooks/123');
        $this->post('/admin/einstellungen/zeitung', $values)->assertSessionHasNoErrors();
        $this->assertSame(static::WEBHOOK, config('game.news.discord_url'));

        Http::fake(['discord.com/*' => Http::response('', 204)]);
        app(NewsManager::class)->path($this->player, 'warrior');
        $this->assertSame(2, DiscordMessage::whereNull('user_id')->count());
        $this->artisan('news:run');
        Http::assertSentCount(2);
        $this->assertSame(0, DiscordMessage::count());

        @unlink($file);
        @unlink("{$file}.lock");
    }

    public function testImages()
    {
        $names = ['banner-new-look', 'new-look', 'new-buildings', 'masterwork', 'decor', 'banner-planet', ...array_map(fn ($type) => "focus-{$type}", array_keys(\App\Game\FocusManager::TYPES)), 'banner-mailbox', 'banner-task', 'banner-enemy', 'banner-mothership', 'banner-setting', 'banner-return', 'banner-two-factor', 'two-factor', 'titan', 'banner-titan', 'territory', 'banner-territory', 'pass', ...array_map(fn ($theme) => "pass-{$theme}", array_keys(\App\Game\PassManager::THEMES)), 'chat', 'banner-chat', 'promo-1', 'promo-2', 'promo-3', 'promo-4', 'promo-schlacht', 'promo-kommandanten', 'promo-reich', 'shot-planet', 'shot-battle', 'shot-starmap', 'shot-commander', 'skins', 'banner-skins', ...array_map(fn ($type) => "card-{$type}", array_keys(\App\Game\SkinManager::SKINS['card'])), 'banner-commander', ...array_map(fn ($type) => "commander-{$type}", array_keys(\App\Game\CommanderManager::COMMANDERS)), 'banner-bug', 'banner-empire', 'fleet-preset', 'banner-friends', 'banner-fleets', 'fleet-join', 'friend-gift', 'banner-tournament', 'cup-1', 'cup-2', 'cup-3', 'stage-1', 'stage-2', 'stage-3', 'achievement-pirate', 'achievement-build', 'achievement-train', 'achievement-mission', 'achievement-expedition', 'achievement-battle', ...array_values(DiscordManager::TYPES), 'banner-news', 'log-victory', 'log-defeat', 'log-scout', 'log-defense', 'log-story', 'banner-season', 'season-artifact', 'season-portal', 'banner-fame', 'news-discord', 'news-battle', 'news-record', 'news-conquest', 'news-alliance', 'news-boss', 'news-market', 'news-wanted', 'news-bounty', 'banner-market', 'banner-alliance', 'banner-bounty', 'banner-contract', 'contract-delivery', 'banner-convoy', 'banner-works', 'banner-workshop', 'banner-espionage', 'spy-post', 'spy-fake', 'banner-council', 'banner-swarm', 'swarm-nest', 'banner-wreck', 'banner-discovery', 'discovery-nebula', 'discovery-asteroids', 'discovery-pulsar', 'discovery-wormhole', 'discovery-wreck', 'discovery-asteroid', 'blueprint', 'megastructure-siege', 'megastructure-guard', 'megastructure-damaged', 'megastructure-shield', 'contract-escort', 'discovery-blackbox', 'discovery-map', 'banner-intercept', 'fleet-group', 'fleet-late', 'fleet-raid', 'fleet-escort', 'contract-scout', 'contract-bounty', 'fairness-protection', 'fairness-ended', 'fairness-weaker', 'fairness-bounty', 'fairness-upkeep', 'banner-war', 'news-war', 'news-war-won'];

        foreach (array_keys(TechnologyManager::TECHNOLOGIES) as $type) {
            $names[] = "technology-{$type}";
        }

        foreach (array_keys(MegastructureManager::TYPES) as $type) {
            $names[] = "megastructure-{$type}";
        }

        foreach (array_keys(DesignManager::MODULES) as $type) {
            $names[] = "module-{$type}";
        }

        foreach (array_keys(CouncilManager::LAWS) as $law) {
            $names[] = "law-{$law}";
        }

        foreach (array_keys(TechnologyManager::PATHS) as $path) {
            $names[] = "path-{$path}";
        }

        foreach (array_keys(EventManager::TYPES) as $type) {
            $names[] = "event-{$type}";
        }

        foreach (array_keys(AchievementManager::ACHIEVEMENTS) as $type) {
            $names[] = "achievement-{$type}";
        }

        foreach ($names as $name) {
            $this->assertFileExists(resource_path("images/art/{$name}.jpg"));
            $this->assertFileExists(public_path("images/art/{$name}.jpg"));
        }
    }
}
