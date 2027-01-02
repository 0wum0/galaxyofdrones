<?php

namespace Tests\Feature\Api;

use App\Game\AccountManager;
use App\Game\MovementManager;
use App\Game\PushManager;
use App\Game\SeasonManager;
use App\Models\Friendship;
use App\Models\GalaxyEvent;
use App\Models\Message;
use App\Models\Movement;
use App\Models\News;
use App\Models\Planet;
use App\Models\PushMessage;
use App\Models\PushSubscription;
use App\Models\Season;
use App\Models\SeasonResult;
use App\Models\User;
use App\Support\Universe;
use App\Support\WebPush;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class SeasonTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();

        $dir = sys_get_temp_dir().'/galaxy-'.getmypid();

        config([
            'game.season.size' => 2,
            'game.season.bot_count' => 2,
            'game.news.is_enabled' => true,
        ]);

        // The tests must not touch the tiles of a real installation.
        $this->app->usePublicPath($this->copyManifest($dir));
        $this->app->useStoragePath($this->app->storagePath());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(sys_get_temp_dir().'/galaxy-'.getmypid());

        parent::tearDown();
    }

    protected function copyManifest($dir)
    {
        File::ensureDirectoryExists($dir);
        File::copy(base_path('public/mix-manifest.json'), "{$dir}/mix-manifest.json");

        return $dir;
    }

    protected function startSeason()
    {
        app(SeasonManager::class)->run();

        return Season::running();
    }

    protected function inSeason($callback)
    {
        return Universe::inSeason(Season::running(), $callback);
    }

    protected function season($method, $uri, array $data = [])
    {
        return $this->json($method, $uri, $data, [Universe::HEADER => Universe::SEASON]);
    }

    /**
     * Get all rows of the main game, without the tables of the seasons.
     */
    protected function snapshot(array $except = [])
    {
        return collect(Schema::getTables())
            ->pluck('name')
            ->reject(fn ($name) => str_starts_with($name, Universe::PREFIX) || in_array($name, ['seasons', 'season_results', ...$except], true))
            ->mapWithKeys(fn ($name) => [$name => DB::table($name)->get()->map(fn ($row) => (array) $row)->all()])
            ->all();
    }

    public function testMainGameIsNotTouched()
    {
        // The day counts as played, whatever galaxy it was.
        $changing = ['news', 'messages', 'notifications', 'player_days'];
        $before = $this->snapshot($changing);

        $season = $this->startSeason();

        $this->assertSame(1, $season->number);
        $this->assertSame('', DB::getTablePrefix());
        $this->assertFalse(Universe::isSeason());

        Passport::actingAs($this->player);
        $this->postJson('/api/season/join')->assertOk()->assertPlainCookie(Universe::COOKIE, Universe::SEASON);

        $this->inSeason(function () {
            $this->artisan('game:tick');
            User::query()->update(['energy' => 7]);
            Cache::put('test', 'season');
        });

        $this->assertNull(Cache::get('test'));
        $this->assertEquals($before, $this->snapshot($changing));

        $this->inSeason(function () {
            $this->assertSame('season', Cache::get('test'));
            $this->assertSame(2, User::where('is_bot', true)->where('id', '>=', Universe::FIRST_BOT_ID)->count());
            $this->assertSame(1, User::where('is_bot', false)->count());
            $this->assertGreaterThan(50, Planet::count());

            $player = User::find($this->player->id);

            $this->assertSame($this->player->username, $player->username);
            $this->assertSame($this->player->password, $player->password);
            $this->assertTrue($player->isStarted());
            $this->assertEquals(7, $player->energy);
        });
    }

    public function testMigrationOfRunningSeason()
    {
        $this->startSeason();
        $tables = [Universe::PREFIX.'alliance_transfers', Universe::PREFIX.'alliance_wishes'];
        array_map([Schema::class, 'dropIfExists'], $tables);

        // It can be repeated.
        foreach ([1, 2] as $time) {
            (require database_path('migrations/2026_12_29_000077_add_alliance_help_and_watch.php'))->up();
        }

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }

        $this->assertTrue(Schema::hasColumns(Universe::PREFIX.'alliances', ['logo', 'energy']));
        $this->assertSame('', DB::getTablePrefix());
    }

    public function testTeamIsTheSame()
    {
        $member = $this->start(User::factory()->create(), 3000);
        $member->forceFill(['role' => User::ROLE_MODERATOR])->save();
        $this->startSeason();
        Passport::actingAs($member);
        $this->postJson('/api/season/join')->assertOk();

        $this->assertSame(User::ROLE_MODERATOR, $this->inSeason(fn () => User::find($member->id)->teamRank()));
        Passport::actingAs($this->inSeason(fn () => User::find($member->id)));
        $this->season('GET', '/api/planet')->assertOk()->assertJsonPath('decor.flag', 'team-moderator');
        $this->season('PUT', '/api/planet/'.$this->inSeason(fn () => User::find($member->id)->capital_id).'/decor/flag')
            ->assertOk()->assertJsonMissingPath('decor.chosen.flag');
        $this->assertContains($member->id, $this->season('GET', '/api/rank/pve')->assertOk()->json('team.*.user_id'));
    }

    public function testFriendsAreTheSame()
    {
        $friend = $this->start(User::factory()->create(['username' => 'kumpel']), 3000);
        $this->startSeason();
        Passport::actingAs($this->player);
        $this->postJson('/api/season/join')->assertOk();

        $this->season('POST', '/api/friend', ['username' => 'kumpel'])->assertOk()->assertJsonPath('sent.0.username', 'kumpel');
        $this->season('GET', '/api/friend/search?q=kum')->assertExactJson(['kumpel']);
        $this->assertSame(1, Message::where('recipient_id', $friend->id)->count());
        Friendship::sole()->update(['accepted_at' => now()]);

        // The friend is not in the season, so nobody can write there.
        $this->season('GET', '/api/friend')->assertJsonPath('friends.0.can_write', false)->assertJsonPath('friends.0.is_online', false);

        Passport::actingAs($friend);
        $this->postJson('/api/season/join')->assertOk();
        $this->inSeason(fn () => User::whereKey($friend->id)->update(['seen_at' => now()]));

        // The season is seen from the main game too.
        Passport::actingAs($this->player);
        $this->season('GET', '/api/friend')->assertJsonPath('friends.0.can_write', true);
        $this->getJson('/api/friend')->assertJsonPath('friends.0.is_online', true)->assertJsonPath('friends.0.is_in_season', true);

        // They help each other in the season, a present always belongs to the main game.
        $this->season('GET', '/api/fleet')->assertOk()->assertJsonCount(0, 'friends');
        $this->season('GET', '/api/friend/planets')->assertOk()->assertJsonPath('members.0.username', 'kumpel')->assertJsonCount(1, 'members.0.planets');
        $this->assertTrue($this->inSeason(fn () => User::find($this->player->id)->isCompanionOf(User::find($friend->id))));
        Friendship::sole()->update(['user_gift_open' => true, 'friend_gift_open' => true]);
        $before = $this->inSeason(fn () => User::find($this->player->id)->energy);
        $main = $this->player->fresh()->energy;
        $energy = $this->season('PUT', '/api/friend/gift')->assertOk()->json('energy');
        $this->assertGreaterThan(0, $energy);
        $this->assertGreaterThanOrEqual($main + $energy, $this->player->fresh()->energy);
        $this->assertEqualsWithDelta($before, $this->inSeason(fn () => User::find($this->player->id)->energy), 50);
    }

    public function testConfigIsRestored()
    {
        $season = $this->startSeason();
        $keys = ['app.speed', 'cache.default', 'starmap.scale', 'starmap.absolute_dir', ...Universe::TIMES];
        $before = array_map(fn ($key) => config($key), $keys);

        try {
            Universe::inSeason($season, function () use ($before) {
                $this->assertEquals($before[0] * 4, config('app.speed'));
                $this->assertSame('sx_', DB::getTablePrefix());
                $this->assertFalse(Universe::inMain(fn () => Universe::isSeason()));
                $this->assertTrue(Universe::isSeason());

                throw new \RuntimeException();
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame($before, array_map(fn ($key) => config($key), $keys));
        $this->assertSame('', DB::getTablePrefix());
    }

    public function testEveryPageOfTheSeasonWorks()
    {
        $this->startSeason();
        app(SeasonManager::class)->join($this->player);

        $this->inSeason(fn () => User::whereKey($this->player->id)->update(['energy' => 123456]));

        Passport::actingAs($this->player);
        $this->getJson('/api/user')->assertOk()->assertJsonPath('energy', (int) $this->player->energy);

        $player = $this->inSeason(fn () => User::find($this->player->id));
        Passport::actingAs($player);

        $this->season('GET', '/api/user')->assertOk()->assertJsonPath('energy', 123456);

        foreach ([
            'sync', 'planet', 'task', 'tutorial', 'news', 'news/fame', 'enemy', 'fleet', 'fairness', 'alliance', 'market', 'contract',
            'technology', 'espionage', 'workshop', 'movement', 'research', 'trophy/pve', 'trophy/pvp', 'message', 'mothership', 'season',
        ] as $uri) {
            $response = $this->season('GET', "/api/{$uri}");
            $this->assertContains($response->status(), [200, 404], $uri.$response->content());
        }

        $this->season('GET', '/api/season')
            ->assertJsonPath('is_season', true)
            ->assertJsonPath('season.is_joined', true)
            ->assertJsonPath('season.player_count', 1);
        $this->season('PUT', '/api/user', ['email' => 'x@example.com', 'is_notification_enabled' => true])->assertStatus(400);

        $this->actingAs($this->player);
        $this->get('/')->assertOk()->assertDontSee('name="universe"', false);
        $this->withUnencryptedCookie(Universe::COOKIE, Universe::SEASON)->get('/')
            ->assertOk()->assertSee('name="universe"', false)->assertSee('tile-season');

        // This player has not joined.
        $other = $this->start(User::factory()->create(), 9000);
        auth()->forgetGuards();
        $this->actingAs($other)->app['auth']->forgetGuards();
        $this->withSession([auth()->guard('web')->getName() => $other->id])
            ->withUnencryptedCookie(Universe::COOKIE, Universe::SEASON)->get('/')->assertRedirect('/');
        $this->assertSame('', DB::getTablePrefix());
    }

    public function testArtifact()
    {
        $season = $this->startSeason();
        app(SeasonManager::class)->join($this->player);
        app(SeasonManager::class)->join($this->admin);

        app(SeasonManager::class)->run();
        $this->assertNull($season->fresh()->artifact_planet_id);

        $this->travelTo($season->artifact_at->copy()->addMinute());
        app(SeasonManager::class)->run();
        $id = $season->fresh()->artifact_planet_id;
        $this->assertNotNull($id);

        $this->inSeason(function () use ($id) {
            $planet = Planet::find($id);
            $this->assertSame(SeasonManager::ARTIFACT_NAME, $planet->display_name);
            $this->assertTrue(Universe::isArtifact($planet));
            $this->assertNotSame(Planet::SIZE_SMALL, $planet->size);
            $this->assertFalse(User::where('is_bot', true)->first()->canOccupy($planet));

            $player = User::find($this->player->id);
            $this->assertTrue($player->canOccupy($planet));
            $player->update(['protected_until' => Carbon::now()->addYear()]);
            $player->occupy($planet);
            $this->assertSame(1, Message::where('recipient_id', $player->id)->count());
        });

        app(SeasonManager::class)->run();
        $season->refresh();
        $this->assertSame($this->player->id, $season->holder_id);
        $this->assertTrue($season->winsAt()->equalTo(Carbon::now()->addDay()));

        // Nobody is protected on this planet, and it has no shield.
        $player = $this->inSeason(fn () => User::find($this->player->id));
        Passport::actingAs($player);
        $this->season('POST', "/api/shield/{$id}")->assertStatus(400);

        $enemy = $this->inSeason(fn () => User::find($this->admin->id));
        Passport::actingAs($enemy);
        $this->season('GET', "/api/planet/{$id}")->assertOk()
            ->assertJsonPath('is_artifact', true)
            ->assertJsonPath('block_reason', null);
        $this->season('GET', "/api/planet/{$player->capital_id}")->assertJsonPath('is_artifact', false);

        // The time starts again with a new holder.
        $this->travel(23)->hours();
        $this->inSeason(fn () => User::find($this->admin->id)->occupy(Planet::find($id)));
        app(SeasonManager::class)->run();
        $this->travel(2)->hours();
        app(SeasonManager::class)->run();
        $this->assertSame(Season::STATE_RUNNING, $season->fresh()->state);
        $this->travel(23)->hours();
        app(SeasonManager::class)->run();

        $season->refresh();
        $this->assertSame(Season::STATE_FINISHED, $season->state);
        $this->assertSame($this->admin->username, $season->winner_name);
        $this->assertSame(1, SeasonResult::where('user_id', $this->admin->id)->value('place'));

        // The api of the old season sends the player to the main game.
        $this->season('GET', '/api/user')->assertUnauthorized();
        $this->get('/tile-season/0/0/0.png')->assertNotFound();
    }

    public function testRewards()
    {
        $season = $this->startSeason();
        $other = $this->start(User::factory()->create(), 9000);

        foreach ([$this->player, $this->admin, $other] as $user) {
            app(SeasonManager::class)->join($user);
        }

        $this->inSeason(function () use ($other) {
            User::whereKey($this->player->id)->update(['experience' => 90000]);
            User::whereKey($other->id)->update(['experience' => 190000]);
        });

        $energy = $this->player->fresh()->energy;
        $solarion = $this->player->fresh()->solarion;

        $this->travelTo($season->ended_at->copy()->addMinute());
        app(SeasonManager::class)->run();
        app(SeasonManager::class)->run();

        // The administrator has only reached the first level.
        $this->assertSame([$other->id, $this->player->id], SeasonResult::orderBy('place')->pluck('user_id')->all());
        $this->assertSame($solarion + 6, $this->player->fresh()->solarion);
        $this->assertGreaterThanOrEqual($energy + 30000, $this->player->fresh()->energy);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->where('message', 'like', '%place 2%')->count());
        $this->assertSame(1, News::where('type', 'season_end')->count());

        // The next one is planned after the break and starts with an empty galaxy.
        $next = Season::orderByDesc('id')->first();
        $this->assertSame(2, $next->number);
        $this->assertSame(Season::STATE_PLANNED, $next->state);
        $this->travelTo($next->starts_at);
        app(SeasonManager::class)->run();
        $this->assertSame(2, Season::running()->number);
        $this->assertSame(0, $this->inSeason(fn () => User::where('is_bot', false)->count()));

        Passport::actingAs($this->player->fresh());
        $this->getJson('/api/season')->assertOk()
            ->assertJsonPath('is_season', false)
            ->assertJsonPath('season.is_joined', false)
            ->assertJsonPath('last.0.own_place', 2)
            ->assertJsonPath('last.0.winner', $other->username);
        $this->getJson('/api/task')->assertOk();
    }

    public function testDisabled()
    {
        config(['game.season.is_enabled' => false]);

        $this->assertNull($this->startSeason());
        $this->assertSame(0, Season::count());

        Passport::actingAs($this->player);
        $this->postJson('/api/season/join')->assertStatus(422)->assertJsonValidationErrors('season');
        $this->getJson('/api/season')->assertOk()->assertJsonPath('season', null)->assertJsonPath('next', null);
        $this->postJson('/api/season/leave')->assertOk();
    }

    public function testAccountIsTakenOver()
    {
        $this->startSeason();

        $name = $this->inSeason(fn () => User::where('is_bot', true)->value('username'));
        $this->player->update(['username' => $name]);
        app(SeasonManager::class)->join($this->player);
        $this->assertSame(1, $this->inSeason(fn () => User::where('username', $name)->count()));

        $this->player->forceFill(['password' => 'changed', 'is_enabled' => false])->save();
        app(SeasonManager::class)->run();

        $player = $this->inSeason(fn () => User::find($this->player->id));
        $this->assertSame($this->player->fresh()->password, $player->password);
        $this->assertFalse((bool) $player->is_enabled);
    }

    public function testFleetsAreShown()
    {
        $this->startSeason();
        app(SeasonManager::class)->join($this->player);
        app(SeasonManager::class)->join($this->admin);

        $player = $this->inSeason(function () {
            $player = User::find($this->player->id);
            $target = User::find($this->admin->id);

            Movement::create([
                'user_id' => $player->id, 'start_id' => $player->capital_id, 'end_id' => $target->capital_id,
                'type' => Movement::TYPE_SCOUT, 'ended_at' => Carbon::now()->addHour(),
            ]);

            return $player;
        });

        Passport::actingAs($player);
        $this->season('GET', '/api/starmap/geo-json/9/0,0,131071,131071')->assertOk()->assertJsonFragment(['type' => 'FeatureCollection']);
        $this->assertSame(0, Movement::count());
        $this->assertInstanceOf(MovementManager::class, app(MovementManager::class));
    }

    public function testPushMessages()
    {
        $this->startSeason();
        Passport::actingAs($this->player);
        $this->postJson('/api/season/join')->assertOk();
        $this->actingAs($this->player, 'web');
        $this->withUnencryptedCookie(Universe::COOKIE, Universe::SEASON)->get('/')->assertOk()
            ->assertSee('season-bar')->assertSee('window.PUSH', false)->assertSee('push-setting', false);
        $sent = [];
        $this->mock(WebPush::class)->shouldReceive('send')->andReturnUsing(function ($endpoint, $key, $auth, $payload) use (&$sent) {
            $sent[] = [$endpoint, json_decode($payload, true)['tag']];

            return 410;
        });

        app(PushManager::class)->subscribe($this->player, 'https://fcm.googleapis.com/x', 'x', 'x', ['attack']);

        $this->inSeason(function () {
            app(PushManager::class)->notify(User::find($this->player->id), 'attack', 'Angriff');
            $this->assertSame([$this->player->id], app(PushManager::class)->wantedBy('attack'));
            $this->assertSame(1, PushMessage::count());
        });

        $this->assertSame(0, PushMessage::count());
        app(PushManager::class)->run();
        $this->assertSame([], $sent);

        // The device of the main game gets the message of the season.
        $this->inSeason(fn () => app(PushManager::class)->run());
        $this->assertSame([['https://fcm.googleapis.com/x', 'season-attack']], $sent);
        $this->assertSame(0, $this->inSeason(fn () => PushMessage::count()));
        $this->assertSame(0, PushSubscription::count());
    }

    public function testAdminPanel()
    {
        $this->startSeason();
        app(SeasonManager::class)->join($this->player);
        $this->inSeason(fn () => User::whereKey($this->player->id)->update(['energy' => 4711]));

        $this->post('/admin/galaxie')->assertRedirect('/admin')->assertPlainCookie(Universe::ADMIN_COOKIE, Universe::SEASON);
        $this->get("/admin/spieler/{$this->player->id}")->assertOk()->assertDontSee('4711')->assertSee('Saison verwalten');

        // The administrator does not have to join the season.
        $this->withUnencryptedCookie(Universe::ADMIN_COOKIE, Universe::SEASON);
        $this->get("/admin/spieler/{$this->player->id}")->assertOk()->assertSee('4711')->assertSee('Zum Hauptspiel');
        $this->get('/admin')->assertOk();
        $this->get('/admin/bots')->assertOk();
        $this->get('/admin/planeten')->assertOk();
        $this->get('/admin/saisons')->assertOk()->assertSee('läuft')->assertDontSee('Du verwaltest gerade');
        $this->get('/admin/einstellungen')->assertOk()->assertSee('Neue Saisons beginnen von selbst');
        $this->post('/admin/galaxie')->assertCookieExpired(Universe::ADMIN_COOKIE);

        $this->post('/admin/werkzeuge/geschenk', ['energy' => 100])->assertSessionHasNoErrors();
        $this->assertNotEquals(4711, $this->player->fresh()->energy);

        // Players stay outside.
        $this->actingAs($this->player)->get('/admin')->assertNotFound();
        $this->actingAs($this->player)->post('/admin/galaxie')->assertNotFound();

        $this->actingAs($this->admin);
        $id = Season::running()->id;
        $this->submit('saisons', $id, ['ended_at' => Carbon::now()->subDays(30)->format('Y-m-d\TH:i')])->assertSessionHasErrors('ended_at');
        $this->assertSame(0, GalaxyEvent::count());
    }

    public function testDeletedAccountLeavesTheSeason()
    {
        config(['game.backup.directory' => $directory = sys_get_temp_dir().'/galaxy-season-'.getmypid()]);
        File::ensureDirectoryExists($directory);

        $season = $this->startSeason();
        app(SeasonManager::class)->join($this->player);
        $season->update(['holder_id' => $this->player->id, 'holder_name' => $this->player->username]);
        $this->assertTrue($this->inSeason(fn () => User::whereKey($this->player->id)->exists()));

        app(AccountManager::class)->delete($this->player->fresh());

        $this->assertModelMissing($this->player);
        $this->assertFalse($this->inSeason(fn () => User::whereKey($this->player->id)->exists()));
        $this->assertSame(0, $this->inSeason(fn () => Planet::where('user_id', $this->player->id)->count()));
        $this->assertNull($season->fresh()->holder_name);

        File::deleteDirectory($directory);
    }
}
