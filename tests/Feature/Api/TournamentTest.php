<?php

namespace Tests\Feature\Api;

use App\Game\TaskManager;
use App\Game\TournamentManager;
use App\Models\Message;
use App\Models\News;
use App\Models\Tournament;
use App\Models\TournamentScore;
use App\Models\User;
use Carbon\Carbon;
use Tests\Feature\Admin\AdminTestCase;

class TournamentTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-12-30 12:00:00', config('game.admin_timezone')));
    }

    protected function tournament($type)
    {
        return Tournament::create([
            'type' => $type, 'starts_at' => Carbon::now(), 'ended_at' => Carbon::now()->addDays(5),
        ]);
    }

    protected function finish(Tournament $tournament)
    {
        $this->travelTo($tournament->ended_at);
        $this->artisan('tournament:run');
    }

    public function testWeeks()
    {
        $this->artisan('tournament:run');
        $this->artisan('tournament:run');

        $first = Tournament::sole();
        $monday = fn ($date) => Carbon::parse($date, config('game.admin_timezone'));

        // The first one starts in the middle of the week.
        $this->assertTrue($first->ended_at->equalTo($monday('2027-01-04')));
        $this->assertSame(1, News::where('type', 'tournament')->count());

        $types = [$first->type];

        for ($i = 0; $i < 3; ++$i) {
            $this->finish(Tournament::orderByDesc('id')->first());
            $types[] = Tournament::orderByDesc('id')->value('type');
        }

        $this->assertCount(4, array_unique($types));
        $this->assertTrue(Tournament::orderByDesc('id')->first()->ended_at->equalTo($monday('2027-01-25')));
        $this->assertSame(1, Tournament::whereNull('finished_at')->count());

        config(['game.tournament.is_enabled' => false]);
        $this->finish(Tournament::orderByDesc('id')->first());
        $this->assertSame(0, Tournament::whereNull('finished_at')->count());
        $this->actingAs($this->player, 'api')->getJson('/api/tournament')->assertOk()->assertJsonPath('tournament', null);
        $this->postJson('/api/tournament/claim')->assertStatus(400);
        $this->getJson('/api/task')->assertJsonPath('tournament', null);
    }

    public function testShortWeek()
    {
        $this->travelTo(Carbon::parse('2027-01-03 12:00:00', config('game.admin_timezone')));
        $this->artisan('tournament:run');

        $this->assertTrue(Tournament::sole()->ended_at->equalTo(Carbon::parse('2027-01-11', config('game.admin_timezone'))));
    }

    public function testScore()
    {
        $this->tournament('train');
        $manager = app(TaskManager::class);

        $manager->track($this->player, TaskManager::TRAIN, 20);
        $manager->track($this->player, TaskManager::TRAIN, 15);
        $manager->track($this->player, TaskManager::BUILD);

        $bot = $this->start(User::factory()->create(['is_bot' => true]), 3000);
        $manager->track($bot, TaskManager::TRAIN, 500);

        $this->assertSame(35, TournamentScore::sole()->points);
        $this->actingAs($this->player, 'api');

        $this->getJson('/api/task')->assertOk()
            ->assertJsonPath('tournament.points', 35)
            ->assertJsonPath('tournament.place', 1)
            ->assertJsonPath('tournament.is_claimable', true);

        $state = $this->getJson('/api/tournament')->assertOk()
            ->assertJsonPath('me.points', 35)
            ->assertJsonPath('player_count', 1)
            ->assertJsonPath('stages.0.is_reached', true)
            ->assertJsonPath('stages.1.is_reached', false)
            ->json();

        // Nobody gets a stage twice.
        $energy = $this->player->fresh()->energy;
        $this->postJson('/api/tournament/claim')->assertOk()
            ->assertJsonPath('stages.0.is_claimed', true)->assertJsonPath('is_claimable', false);
        $this->assertSame($energy + $state['stages'][0]['reward']['energy'], $this->player->fresh()->energy);
        $this->postJson('/api/tournament/claim')->assertStatus(400);

        // The next two stages at once.
        $solarion = $this->player->fresh()->solarion;
        $manager->track($this->player, TaskManager::TRAIN, 1000);
        $this->postJson('/api/tournament/claim')->assertOk();
        $this->assertSame($solarion + 3, $this->player->fresh()->solarion);
    }

    public function testCups()
    {
        config()->set('app.default_locale', 'de');
        app()->setLocale('de');
        $this->withHeader('Accept-Language', 'de');

        $tournament = $this->tournament('pirate');
        $manager = app(TournamentManager::class);
        $third = $this->start(User::factory()->create(['username' => 'dritter']), 3000);
        $cheater = $this->start(User::factory()->create(['username' => 'schummler']), 5000);
        $chef = $this->start($this->admin, 7000);

        $manager->score($cheater, 'pirate', 100);
        $manager->score($this->player, 'pirate', 4);
        $this->travel(1)->minutes();
        // The same points, but later.
        $manager->score($chef, 'pirate', 4);
        $manager->score($third, 'pirate', 2);
        $cheater->update(['is_enabled' => false]);

        $this->actingAs($chef, 'api')->getJson('/api/tournament')->assertOk()
            ->assertJsonPath('me.place', 2)
            ->assertJsonPath('player_count', 3)
            ->assertJsonPath('players.0.username', $this->player->username);

        $solarion = $this->player->fresh()->solarion;
        $this->finish($tournament);
        $this->finish($tournament);

        $this->assertSame(
            [$this->player->id => 1, $chef->id => 2, $third->id => 3, $cheater->id => null],
            TournamentScore::orderByRaw('place is null, place')->pluck('place', 'user_id')->all()
        );

        // The stage which was not claimed gives no solarion.
        $this->assertSame($solarion + TournamentManager::PLACES[1][1], $this->player->fresh()->solarion);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->where('message', 'like', '%Gold-Pokal%')->count());
        $this->assertSame(0, Message::where('recipient_id', $cheater->id)->count());

        app()->setLocale('de');
        $news = News::where('type', 'tournament_end')->sole();
        $this->assertStringContainsString($this->player->username, $news->title);
        $this->assertStringContainsString('Piratenjagd', $news->body);

        $this->actingAs($this->player, 'api');
        $moment = collect($this->getJson('/api/sync')->json('celebrations'))->firstWhere('type', 'cup');
        $this->assertStringContainsString('Gold-Pokal', $moment['title']);
        $this->assertNotEmpty($moment['clips']);

        $this->getJson("/api/user/{$this->player->username}")->assertOk()
            ->assertJsonCount(1, 'cups')->assertJsonPath('cups.0.place', 1)->assertJsonPath('cups.0.name', 'Piratenjagd');
        $this->getJson('/api/tournament')->assertJsonPath('history.0.players.2.username', 'dritter');
    }

    public function testEndNowInAdminPanel()
    {
        $tournament = $this->tournament('build');
        app(TournamentManager::class)->score($this->player, 'build', 3);

        $this->submit('turniere', $tournament->id, [
            'ended_at' => Carbon::now(config('game.admin_timezone'))->format('Y-m-d\TH:i:s'),
        ])->assertSessionHasNoErrors();
        $this->artisan('tournament:run');

        $this->assertNotNull($tournament->fresh()->finished_at);
        $this->assertSame(1, TournamentScore::sole()->place);
        $this->submit('turniere', $tournament->id, ['ended_at' => '2030-01-01T00:00:00'])->assertSessionHasErrors('ended_at');
    }
}
