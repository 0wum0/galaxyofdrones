<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Game\DesignManager;
use App\Game\EspionageManager;
use App\Game\TechnologyManager;
use App\Models\ListeningPost;
use App\Models\ListeningReport;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\UnitDesign;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class EspionageTest extends AdminTestCase
{
    protected $enemy;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();

        config(['game.fairness.is_enabled' => false, 'game.discovery.is_enabled' => false]);

        $this->enemy = $this->start(User::factory()->create(['username' => 'gegner']), 3000);

        foreach ([$this->player, $this->enemy] as $user) {
            $user->update(['energy' => 100000, 'last_energy_changed' => now(), 'last_login' => now(), 'protected_until' => null]);
        }
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function level(User $user, $level)
    {
        for ($experience = 0; $user->fresh()->level < $level && $experience < 100000000; $experience = $experience * 2 + 100) {
            $user->fresh()->update(['experience' => $experience]);
        }

        $this->assertGreaterThanOrEqual($level, $user->fresh()->level);
    }

    protected function hide($strength = 100)
    {
        return ListeningPost::create([
            'user_id' => $this->player->id, 'planet_id' => $this->enemy->capital_id, 'target_id' => $this->enemy->id,
            'strength' => $strength, 'report_at' => now()->addHours(3), 'expires_at' => now()->addDays(3),
        ]);
    }

    protected function scout(User $user, $quantity, array $values = [])
    {
        $unit = Unit::findByType(Unit::TYPE_SCOUT);
        Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $unit->id], ['quantity' => $quantity]);

        return $this->by($user)->postJson("/api/movement/scout/{$this->enemy->capital_id}", ['quantity' => $quantity] + $values);
    }

    public function testDesign()
    {
        $fighter = Unit::where('type', Unit::TYPE_FIGHTER)->first();
        $this->player->units()->attach($fighter->id, ['is_researched' => true, 'quantity' => 0]);
        $url = "/api/design/{$fighter->id}";

        // The first slot opens with the second level.
        $this->by($this->player)->putJson($url, ['modules' => ['laser']])->assertOk();
        $this->assertSame(0, UnitDesign::count());

        $this->level($this->player, 5);
        $this->assertLessThan(9, $this->player->fresh()->level);
        $energy = $this->player->fresh()->energy;

        $this->by($this->player)->getJson('/api/design')->assertOk()
            ->assertJsonPath('slots.1.is_open', true)
            ->assertJsonPath('slots.2.is_open', false)
            ->assertJsonCount(3, 'units');

        $this->putJson($url, ['modules' => ['moon']])->assertStatus(422);
        $this->putJson($url, ['modules' => ['sensor']])->assertStatus(422);
        $this->putJson('/api/design/8', ['modules' => ['engine']])->assertStatus(422);
        $this->putJson($url, ['modules' => ['laser', 'laser', 'laser']])->assertOk()
            ->assertJsonPath('units.2.modules', ['laser', 'laser', null])
            ->assertJsonPath('units.2.remaining', 21600);
        $this->assertEquals($energy - 6000, $this->player->fresh()->energy);

        $tuned = app(TechnologyManager::class)->tune($this->player->fresh(), Unit::find($fighter->id));
        $this->assertEqualsWithDelta($fighter->attack * 1.16, $tuned->attack, 0.01);
        $this->assertEqualsWithDelta($fighter->speed * 0.92, $tuned->speed, 0.01);
        $this->assertEquals($fighter->defense, $tuned->defense);
        $this->assertEquals($fighter->attack, app(TechnologyManager::class)->tune($this->enemy, Unit::find($fighter->id))->attack);

        // The workshop needs a break, but saving the same again is fine.
        $this->putJson($url, ['modules' => ['armor']])->assertStatus(422);
        $this->putJson($url, ['modules' => ['laser', 'laser']])->assertOk();
        $this->travel(7)->hours();
        $this->player->fresh()->update(['energy' => 0, 'last_energy_changed' => now()]);
        $this->by($this->player)->putJson($url, ['modules' => ['armor', 'laser']])->assertStatus(422);
        $this->putJson($url, ['modules' => [null, null]])->assertOk();
        $this->assertSame([], array_filter(UnitDesign::sole()->modules()));

        UnitDesign::sole()->update(['slot_1' => 'laser', 'slot_3' => 'laser']);
        $this->assertEqualsWithDelta(1.08, app(DesignManager::class)->factors($this->player->fresh())[$fighter->id]['attack'], 0.001);
        config(['game.design.is_enabled' => false]);
        $this->assertSame([], app(DesignManager::class)->factors($this->player->fresh()));
        $this->putJson($url, ['modules' => []])->assertStatus(422);
    }

    public function testScoutsHideAPost()
    {
        $energy = $this->player->fresh()->energy;
        $this->by($this->player)->getJson("/api/planet/{$this->enemy->capital_id}")->assertOk()
            ->assertJsonPath('post.error', null)
            ->assertJsonPath('post.cost', 1500);

        $this->scout($this->player, 10, ['has_post' => 1])->assertOk();
        $this->assertEquals($energy - 1500, $this->player->fresh()->energy);
        $this->scout($this->player, 10, ['has_post' => 1])->assertStatus(422);
        $this->scout($this->player, 10)->assertOk();

        $movement = Movement::where('has_post', true)->sole();
        $this->travelTo($movement->ended_at->copy()->addSecond());
        app(CompletionManager::class)->finishExpired(100);

        $post = ListeningPost::sole();
        $this->assertSame([250, false, $this->enemy->id], [$post->strength, $post->is_found, (int) $post->target_id]);
        $this->getJson("/api/planet/{$this->enemy->capital_id}")->assertJsonPath('post.exists', true);

        // The target does not see it.
        $this->by($this->enemy)->getJson('/api/espionage')->assertOk()->assertJsonCount(0, 'found')->assertJsonCount(0, 'posts');
    }

    public function testDetectedScoutsLoseThePost()
    {
        $scout = Unit::findByType(Unit::TYPE_SCOUT);
        Population::create(['planet_id' => $this->enemy->capital_id, 'unit_id' => $scout->id, 'quantity' => 1000]);
        $this->scout($this->player, 10, ['has_post' => 1])->assertOk();
        $this->travelTo(Movement::sole()->ended_at->copy()->addSecond());
        app(CompletionManager::class)->finishExpired(100);
        $this->assertSame(0, ListeningPost::count());
    }

    public function testReturnedScoutsBringThePostBack()
    {
        $this->scout($this->player, 10, ['has_post' => 1])->assertOk();
        $energy = $this->player->fresh()->energy;
        $this->enemy->capital->shield()->create(['ended_at' => now()->addDays(9)]);
        $this->travelTo(Movement::sole()->ended_at->copy()->addSecond());
        app(CompletionManager::class)->finishExpired(100);
        $this->assertSame(0, ListeningPost::count());
        $this->assertGreaterThanOrEqual($energy + 1500, $this->player->fresh()->energy);
    }

    public function testReports()
    {
        $post = $this->hide();
        $planet = $this->enemy->capital;
        $fighter = Unit::where('type', Unit::TYPE_FIGHTER)->first();
        Population::create(['planet_id' => $planet->id, 'unit_id' => $fighter->id, 'quantity' => 100]);
        Stock::updateOrCreate(['planet_id' => $planet->id, 'resource_id' => 1], ['quantity' => 1000, 'last_quantity_changed' => now()]);
        $this->artisan('espionage:run')->assertSuccessful();
        $this->assertSame(0, ListeningReport::count());

        $this->travel(4)->hours();
        $this->artisan('espionage:run');
        $report = ListeningReport::sole();
        $this->assertFalse($report->is_fake);
        $this->assertSame(100, $report->data['units'][$fighter->id]);
        $this->assertSame(1000, $report->data['defense']);

        $response = $this->by($this->player)->getJson('/api/espionage')->assertOk()
            ->assertJsonPath('posts.0.username', 'gegner')
            ->assertJsonPath('posts.0.reports.0.units.0.quantity', 100)
            ->assertJsonPath('posts.0.reports.0.can_check', true);
        $this->assertStringNotContainsString('fake', $response->getContent());
        $this->assertStringNotContainsString('strength', $response->getContent());

        // The target finds the post and looks harmless.
        $post->update(['strength' => 0]);
        $scout = Unit::findByType(Unit::TYPE_SCOUT);
        Population::create(['planet_id' => $planet->id, 'unit_id' => $scout->id, 'quantity' => 10]);

        for ($i = 0; $i < 20 && ! $post->fresh()->is_found; $i++) {
            $this->by($this->enemy)->postJson('/api/espionage/sweep')->assertOk();
            $this->postJson('/api/espionage/sweep')->assertStatus(422);
            $this->enemy->fresh()->update(['swept_at' => null]);
        }

        $this->getJson('/api/espionage')->assertJsonPath('found.0.username', 'spieler-zwei')->assertJsonPath('found.0.mode', null);
        $this->postJson("/api/espionage/found/{$post->id}", ['action' => 'party'])->assertStatus(422);
        $this->postJson("/api/espionage/found/{$post->id}", ['action' => 'weak'])->assertOk()->assertJsonPath('found.0.mode', 'weak');

        $this->travel(4)->hours();
        $this->artisan('espionage:run');
        $fake = ListeningReport::orderByDesc('id')->first();
        $this->assertTrue($fake->is_fake);
        $this->assertLessThanOrEqual(40, $fake->data['units'][$fighter->id]);
        $this->assertLessThan(1000, $fake->data['defense']);

        $this->postJson("/api/espionage/found/{$post->id}", ['action' => 'strong'])->assertOk();
        $strong = app(EspionageManager::class)->report($post->fresh());
        $this->assertGreaterThanOrEqual(250, $strong->data['units'][$fighter->id]);

        // A check finds the truth or nothing.
        $post->update(['strength' => 1000000]);
        $this->by($this->player)->postJson("/api/espionage/post/{$post->id}/check")->assertOk()->assertJsonPath('posts.0.reports.0.can_check', false);
        $this->assertContains($strong->fresh()->verdict, ['fake', 'unclear']);
        $this->postJson("/api/espionage/post/{$post->id}/check")->assertStatus(422);

        foreach (range(1, 10) as $i) {
            app(EspionageManager::class)->report($post->fresh());
        }

        $this->assertSame(EspionageManager::REPORTS, $post->reports()->count());

        // Others can not do anything with it.
        $this->by($this->enemy)->deleteJson("/api/espionage/post/{$post->id}")->assertStatus(422);
        $this->postJson("/api/espionage/post/{$post->id}/check")->assertStatus(422);
        $this->by($this->player)->postJson("/api/espionage/found/{$post->id}", ['action' => 'destroy'])->assertStatus(422);

        $this->by($this->enemy)->postJson("/api/espionage/found/{$post->id}", ['action' => 'destroy'])->assertOk()->assertJsonCount(0, 'found');
        $this->assertSame(0, ListeningPost::count());
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());
    }

    public function testPostsEnd()
    {
        $post = $this->hide();
        $this->travel(4)->days();
        $this->artisan('espionage:run');
        $this->assertNull($post->fresh());
        $this->assertStringContainsString('energy', Message::where('recipient_id', $this->player->id)->sole()->message);

        // Without the enemy there is nothing to hear.
        $post = $this->hide();
        $this->enemy->capital->update(['user_id' => $this->admin->id]);
        $this->travel(4)->hours();
        $this->artisan('espionage:run');
        $this->assertNull($post->fresh());

        $post = $this->hide();
        $this->by($this->player)->deleteJson("/api/espionage/post/{$post->id}")->assertOk()->assertJsonCount(0, 'posts');
        $this->assertNull($post->fresh());
    }

    public function testBots()
    {
        $this->hide(0);
        $this->enemy->update(['is_bot' => true]);
        $this->enemy->units()->attach(3, ['is_researched' => true, 'quantity' => 0]);
        $this->level($this->enemy, 3);
        Population::create(['planet_id' => $this->enemy->capital_id, 'unit_id' => 2, 'quantity' => 50]);

        for ($i = 0; $i < 400; $i++) {
            $bot = tap($this->enemy->fresh())->update(['swept_at' => null, 'energy' => 100000]);
            app(EspionageManager::class)->playBot($bot);
            app(DesignManager::class)->playBot($bot->fresh());
        }

        $post = ListeningPost::first();
        $this->assertTrue(! $post || $post->mode !== null);
        $this->assertSame('laser', UnitDesign::sole()->slot_1);
        $this->assertNull(UnitDesign::sole()->slot_3);
    }
}
