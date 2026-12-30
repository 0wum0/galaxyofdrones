<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Game\MoonManager;
use App\Game\SensorManager;
use App\Game\TechnologyManager;
use App\Models\BattleLog;
use App\Models\GalaxyEvent;
use App\Models\Message;
use App\Models\Moon;
use App\Models\Movement;
use App\Models\News;
use App\Models\Planet;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class MoonTest extends AdminTestCase
{
    protected $enemy;

    protected $fighter;

    protected $moon;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();
        config(['game.discovery.is_enabled' => false]);

        $this->enemy = $this->start(User::factory()->create(), 3000);
        User::query()->update(['protected_until' => null, 'energy' => 1000000, 'last_energy_changed' => now(), 'last_login' => now()]);
        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->where('attack', 25)->first();

        foreach ([$this->player, $this->enemy] as $user) {
            Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => 2000]);
        }

        $capital = $this->player->fresh()->capital;
        $this->moon = Moon::create(['planet_id' => $capital->id, 'type' => 1, 'x' => $capital->x + 40, 'y' => $capital->y]);
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function send(User $user, $quantity)
    {
        return $this->by($user)->postJson("/api/discovery/moon/{$this->moon->id}", [
            'planet_id' => $user->capital_id, 'quantity' => [$this->fighter->id => $quantity],
        ]);
    }

    protected function arrive()
    {
        $this->travelTo(Movement::where('type', Movement::TYPE_MOON)->where('is_joined', false)->max('ended_at'));
        $this->travel(1)->seconds();
        app(CompletionManager::class)->finishExpired(100);
        $this->moon->refresh();
    }

    public function testForm()
    {
        Moon::query()->delete();
        $manager = app(MoonManager::class);
        $planet = $this->player->fresh()->capital;
        $planet->update(['size' => 2]);
        $battleLog = BattleLog::create([
            'attacker_id' => $this->enemy->id, 'defender_id' => $this->player->id,
            'start_id' => $this->enemy->capital_id, 'end_id' => $planet->id, 'start_name' => 'A', 'end_name' => 'B',
            'type' => BattleLog::TYPE_ATTACK, 'winner' => BattleLog::WINNER_DEFENDER,
        ]);
        config(['game.moon.max_chance' => 25]);
        $this->assertEquals(2, $manager->chance(5000));
        $this->assertEquals(25, $manager->chance(1000000));

        config(['game.moon.max_chance' => 0]);
        $this->assertNull($manager->form($battleLog, 1000000));

        config(['game.moon.max_chance' => 100]);
        $this->assertNotNull($moon = $manager->form($battleLog, 1000000));
        $this->assertEquals($this->player->id, $moon->user_id);
        $this->assertTrue($moon->protected_until->isFuture());
        $this->assertSame('moon', News::latest('id')->first()->type);
        $this->assertStringContainsString($moon->name, Message::where('recipient_id', $this->enemy->id)->latest('id')->first()->message);

        // There is only one moon for each planet.
        $this->assertNull($manager->form($battleLog, 1000000));

        // Who has too many moons does not get more.
        $moon->delete();
        config(['game.moon.max_per_player' => 0]);
        $this->assertNull($manager->form($battleLog, 1000000)->user_id);
    }

    public function testLandAndBuild()
    {
        $url = "/api/discovery/moon/{$this->moon->id}";
        $capital = $this->player->fresh()->capital;
        $this->by($this->player)->getJson($url)->assertOk()->assertJsonPath('action', 'land')->assertJsonPath('defense', 0);
        $this->getJson("/api/planet/{$capital->id}")->assertOk()->assertJsonPath('moon.id', $this->moon->id);
        $this->postJson("{$url}/mine")->assertStatus(422);

        $bounds = implode(',', [max(0, $capital->x - 900), max(0, $capital->y - 900), $capital->x + 900, $capital->y + 900]);
        $status = fn () => collect($this->getJson("/api/starmap/geo-json/9/{$bounds}")->assertOk()->json('features'))
            ->first(fn ($feature) => ($feature['properties']['kind'] ?? '') === 'moon')['properties']['status'];
        $this->assertSame('free', $status());

        $this->send($this->player, 100)->assertOk();
        $this->arrive();
        $this->assertEquals($this->player->id, $this->moon->user_id);
        $this->assertSame('own', $status());
        $this->getJson($url)->assertOk()->assertJsonPath('action', 'guard')->assertJsonPath('guards.0.units.0.quantity', 100);
        $this->getJson('/api/discovery')->assertOk()->assertJsonPath('own_moons.0.id', $this->moon->id)->assertJsonCount(0, 'moons');

        // The mine helps all planets.
        $rate = $capital->fresh()->mining_rate;
        $energy = $this->player->fresh()->energy;
        $this->postJson("{$url}/mine")->assertOk();
        $this->assertSame($energy - 4000, $this->player->fresh()->energy);
        $this->postJson("{$url}/radar")->assertStatus(422);
        $this->travel(1801)->seconds();
        app(CompletionManager::class)->finishExpired(100);
        $this->assertSame(1, $this->moon->refresh()->mine);
        $this->assertNull($this->moon->building);
        $this->assertEquals((int) round($rate * 1.02), $capital->fresh()->mining_rate);

        // The time can be skipped with Solarion.
        $this->player->fresh()->update(['solarion' => 5]);
        $this->by($this->player)->postJson("{$url}/radar")->assertOk();
        $this->postJson("/api/speedup/moon/{$this->moon->id}")->assertOk()->assertJsonPath('remaining', 0);
        $this->assertSame(1, $this->moon->refresh()->radar);
        $this->assertCount(2, app(SensorManager::class)->sensors($this->player->fresh()));

        // Nobody else can use it.
        $this->by($this->enemy)->postJson("{$url}/mine")->assertStatus(422);
        $this->deleteJson($url)->assertStatus(422);
        $this->postJson("/api/speedup/moon/{$this->moon->id}")->assertStatus(400);

        $this->by($this->player)->deleteJson("{$url}/guards")->assertOk();
        $this->assertSame(Movement::TYPE_SUPPORT, Movement::sole()->type);
        $this->deleteJson($url)->assertOk();
        $this->assertNull($this->moon->refresh()->user_id);
        $this->assertEquals($rate, $capital->fresh()->mining_rate);
    }

    public function testBattle()
    {
        $this->send($this->player, 10)->assertOk();
        $this->arrive();
        $this->moon->update(['mine' => 2, 'fortress' => 1]);
        $url = "/api/discovery/moon/{$this->moon->id}";
        $this->by($this->enemy)->getJson($url)->assertOk()
            ->assertJsonPath('reason', 'protected')->assertJsonPath('guards', [])->assertJsonPath('building', null);
        $this->send($this->enemy, 10)->assertStatus(422);
        $this->travel(13)->hours();

        // Too weak.
        $messages = Message::where('recipient_id', $this->player->id)->count();
        $this->send($this->enemy, 5)->assertOk();
        $this->assertSame($messages + 1, Message::where('recipient_id', $this->player->id)->count());
        $this->assertSame(1, $this->player->fresh()->incomingUserAttackMovementCount());
        $this->by($this->player)->getJson($url)->assertJsonCount(1, 'sieges')->assertJsonCount(1, 'guards');
        $this->getJson('/api/fleet/'.Movement::where('is_joined', false)->sole()->id)->assertOk()
            ->assertJsonPath('status', 'hostile')->assertJsonPath('structure', $this->moon->name);
        $this->arrive();
        $this->assertEquals($this->player->id, $this->moon->user_id);
        $this->assertSame(2, $this->moon->mine);

        // Strong enough.
        $this->send($this->enemy, 1000)->assertOk();
        $this->arrive();
        $this->assertEquals($this->enemy->id, $this->moon->user_id);
        $this->assertSame([1, 0], [$this->moon->mine, $this->moon->fortress]);
        $this->assertTrue($this->moon->protected_until->isFuture());
        $guard = Movement::where('type', Movement::TYPE_MOON)->sole();
        $this->assertTrue($guard->is_joined);
        $this->assertEquals($this->enemy->id, $guard->user_id);
        $this->assertSame(0, $this->player->fresh()->incomingUserAttackMovementCount());

        $this->assertSame(2, BattleLog::where('type', BattleLog::TYPE_MOON)->count());

        foreach ([$this->player, $this->enemy] as $user) {
            $this->by($user)->getJson('/api/battle-log')->assertOk()->assertDontSee('messages.battle_log');
        }
    }

    public function testLimitAndSwitch()
    {
        config(['game.moon.max_per_player' => 1]);
        $planet = $this->enemy->fresh()->capital;
        Moon::create(['planet_id' => $planet->id, 'user_id' => $this->player->id, 'x' => 1, 'y' => 1]);
        $url = "/api/discovery/moon/{$this->moon->id}";
        $this->by($this->player)->getJson($url)->assertOk()->assertJsonPath('reason', 'full');
        $this->send($this->player, 10)->assertStatus(422);

        config(['game.moon.max_per_player' => 3]);
        $this->send($this->player, 10)->assertOk();
        $this->arrive();
        config(['game.moon.is_enabled' => false]);
        $this->getJson($url)->assertNotFound();
        $this->artisan('discovery:run')->assertSuccessful();
        $this->assertSame(Movement::TYPE_SUPPORT, Movement::sole()->type);
    }

    public function testEclipse()
    {
        $this->moon->update(['user_id' => $this->player->id, 'mine' => 5, 'radar' => 1, 'fortress' => 1]);
        app(TechnologyManager::class)->sync($this->player->id);

        $manager = app(MoonManager::class);
        $rate = fn () => $this->player->capital->fresh()->mining_rate;
        $values = fn () => [$manager->bonus($this->player, Moon::MINE), $manager->radars($this->player)[0]['range'], $manager->defense($this->moon->fresh())];
        [$before, $normal] = [$rate(), $values()];

        config(['game.event.is_enabled' => true]);
        $this->artisan('galaxy:run');
        $this->artisan('galaxy:run');

        $event = GalaxyEvent::where('type', 'eclipse')->sole();
        $this->assertGreaterThanOrEqual(24, Carbon::now()->diffInHours($event->starts_at));
        $this->assertSame('18:00', $event->starts_at->copy()->setTimezone(config('game.admin_timezone'))->format('H:i'));
        $this->assertSame($normal, $values());

        $this->travelTo($event->starts_at->copy()->addMinute());
        $this->artisan('galaxy:run');
        $this->assertEqualsWithDelta([2 * $normal[0], 2 * $normal[1], 2 * $normal[2]], $values(), 1);
        $this->assertGreaterThanOrEqual($before, $rate());
        $this->by($this->player)->getJson("/api/discovery/moon/{$this->moon->id}")->assertOk()->assertJsonPath('is_eclipse', true);

        $this->travelTo($event->ended_at->copy()->addMinute());
        $this->artisan('galaxy:run');
        $this->assertSame($normal, $values());
        $this->assertSame($before, $rate());

        // The next one comes two weeks later.
        $this->assertSame(1, GalaxyEvent::where('type', 'eclipse')->count());
        $this->travel(13)->days();
        $this->artisan('galaxy:run');
        $this->assertSame(2, GalaxyEvent::where('type', 'eclipse')->count());
    }
}
