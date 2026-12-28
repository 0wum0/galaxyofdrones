<?php

namespace Tests\Feature\Api;

use App\Game\AllianceManager;
use App\Game\BotManager;
use App\Game\CelebrationManager;
use App\Game\EnemyManager;
use App\Game\MovementManager;
use App\Models\Alliance;
use App\Models\BattleLog;
use App\Models\Enemy;
use App\Models\GalaxyEvent;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class EnemyTest extends AdminTestCase
{
    protected $other;

    protected $manager;

    protected $fighter;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->manager = app(EnemyManager::class);
        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderBy('id')->first();
        $this->other = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->player->update(['energy' => 5000, 'last_login' => now()]);

        foreach (range(1, 12) as $i) {
            $this->planet(1200 + $i * 50);
        }

        foreach ([$this->player, $this->other] as $user) {
            Population::create(['planet_id' => $user->capital_id, 'unit_id' => $this->fighter->id, 'quantity' => 1000]);
        }
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function alliance()
    {
        $alliance = app(AllianceManager::class)->create($this->player->fresh(), ['name' => 'Sternenbund', 'tag' => 'STB', 'is_open' => true]);
        app(AllianceManager::class)->join($this->other, $alliance);

        return $alliance;
    }

    protected function attack(User $user, Enemy $enemy, $quantity)
    {
        $this->by($user)->postJson("/api/movement/attack/{$enemy->planet_id}", [
            'quantity' => [$this->fighter->id => $quantity],
        ])->assertOk();

        return Movement::orderByDesc('id')->first();
    }

    protected function finish(Movement $movement)
    {
        $movement->update(['ended_at' => now()]);
        app(MovementManager::class)->finish($movement->fresh());

        return Movement::orderByDesc('id')->first();
    }

    public function testPiratesAppear()
    {
        $this->assertSame(1, $this->manager->run());
        $this->assertSame(0, $this->manager->run());

        $enemy = Enemy::first();
        $this->assertSame($this->player->id, $enemy->user_id);
        $this->assertNull($enemy->planet->user_id);
        $this->assertSame(0, Planet::starter()->whereKey($enemy->planet_id)->count());

        $this->travel(5)->hours();
        $this->assertSame(1, $this->manager->run());
        $this->travel(5)->hours();
        $this->assertSame(0, $this->manager->run());
        $this->assertSame(2, Enemy::count());

        $this->by($this->player)->getJson('/api/enemy')->assertOk()->assertJsonCount(2, 'pirates')->assertJsonPath('boss', null)->assertJsonPath('alliance', null);
        $this->getJson('/api/user')->assertJsonCount(2, 'enemy_ids');
        $this->getJson("/api/planet/{$enemy->planet_id}")->assertJsonPath('enemy.id', $enemy->id)->assertJsonPath('can_occupy', false);
        $this->assertStringContainsString('"enemy"', $this->getJson('/api/starmap/geo-json/9/0,0,3000,3000')->assertOk()->getContent());
        $this->by($this->other)->getJson('/api/enemy')->assertJsonCount(0, 'pirates');

        $this->travel(2)->days();
        config()->set('game.enemy.is_pirate_enabled', false);
        $this->manager->run();
        $this->assertSame(0, Enemy::count());
    }

    public function testFightPirates()
    {
        $enemy = $this->manager->spawnPirate($this->player);
        $enemy->update(['health' => 1000, 'max_health' => 1000, 'energy' => 4000, 'experience' => 100, 'solarion' => 1]);

        // Other players can help: 10 * 25 of 1000.
        $back = $this->finish($this->attack($this->other, $enemy, 10));
        $this->assertSame(750, $enemy->fresh()->health);
        $this->assertSame(6, (int) $back->units->first()->pivot->quantity);
        $this->assertSame($this->other->capital_id, $back->end_id);

        // A single unit is always lost.
        $count = Movement::count();
        $this->finish($this->attack($this->player, $enemy, 1));
        $this->assertSame($count, Movement::count());
        $this->assertSame(725, $enemy->fresh()->health);

        // The second fleet comes too late and does not fight.
        $late = $this->attack($this->other, $enemy, 10);
        $this->travel(1)->minutes();
        $energy = $this->player->fresh()->energy;
        $this->finish($this->attack($this->player, $enemy, 100));
        $this->assertModelMissing($enemy);

        $player = $this->player->fresh();
        $this->assertEqualsWithDelta(3000, $player->energy - $energy, 10);
        $this->assertSame($this->player->solarion + 1, $player->solarion);
        $this->assertSame($this->other->solarion, $this->other->fresh()->solarion);
        $this->assertStringContainsString('3,000', Message::where('recipient_id', $player->id)->first()->message);
        $this->assertSame([1, 1], UserActivity::where('type', 'pirate')->orderBy('user_id')->pluck('count')->all());

        Planet::whereKey($enemy->planet_id)->update(['user_id' => $this->admin->id]);
        $logs = BattleLog::count();
        $back = $this->finish($late);
        $this->assertSame($logs, BattleLog::count());
        $this->assertSame(10, (int) $back->units->first()->pivot->quantity);

        $this->assertSame(0, $player->winningBattleLogCount() + $player->losingBattleLogCount());
        $this->by($player)->getJson('/api/battle-log')->assertOk()->assertJsonPath('data.0.enemy.health', 0)->assertJsonPath('data.0.enemy.damage', 725);
    }

    public function testBountyEvent()
    {
        $enemy = $this->manager->spawnPirate($this->player);
        $enemy->update(['health' => 1000, 'max_health' => 1000, 'energy' => 4000, 'experience' => 100, 'solarion' => 1]);
        GalaxyEvent::create(['type' => 'hunt', 'bonus' => 50, 'starts_at' => now(), 'ended_at' => now()->addDay()]);

        $this->by($this->player)->getJson('/api/enemy')->assertJsonPath('pirates.0.reward', ['energy' => 6000, 'experience' => 150, 'solarion' => 1]);

        $before = $this->player->fresh();
        $this->finish($this->attack($this->player, $enemy, 100));
        $player = $this->player->fresh();
        $this->assertEqualsWithDelta(6000, $player->energy - $before->energy, 10);
        $this->assertSame([150, 1], [$player->experience - $before->experience, $player->solarion - $before->solarion]);
    }

    public function testBoss()
    {
        $this->by($this->player)->postJson('/api/enemy/boss', ['level' => 1])->assertStatus(403);

        $alliance = $this->alliance();
        $this->by($this->other)->postJson('/api/enemy/boss', ['level' => 1])->assertStatus(403);
        $this->by($this->player)->postJson('/api/enemy/boss', ['level' => 2])->assertStatus(400);
        $this->postJson('/api/enemy/boss', ['level' => 1])->assertOk();
        $this->postJson('/api/enemy/boss', ['level' => 1])->assertStatus(400);

        $boss = Enemy::first();
        $this->assertSame(1000, $boss->health);
        $this->by($this->other)->getJson('/api/enemy')->assertJsonPath('boss.id', $boss->id);
        $this->getJson('/api/alliance/message')->assertJsonPath('data.0.username', $this->player->username);

        // Others are not allowed to attack.
        $third = $this->start(User::factory()->create(['username' => 'ben']), 3000);
        $this->by($third)->postJson("/api/movement/attack/{$boss->planet_id}", ['quantity' => [$this->fighter->id => 1]])->assertStatus(403);
        $this->getJson("/api/planet/{$boss->planet_id}")->assertJsonPath('enemy.can_attack', false);

        $this->finish($this->attack($this->player, $boss, 20));
        $this->assertSame(500, $boss->fresh()->health);

        // A fleet of a former member returns.
        $movement = $this->attack($this->other, $boss, 20);
        app(AllianceManager::class)->leave($this->other->fresh());
        $this->finish($movement);
        $this->assertSame(500, $boss->fresh()->health);
        app(AllianceManager::class)->join($this->other->fresh(), $alliance);

        $this->finish($this->attack($this->other, $boss, 20));
        $this->assertContains('boss', array_column(app(CelebrationManager::class)->get($this->player), 'type'));
        $this->assertSame(0, Enemy::count());
        $this->assertSame(1, $alliance->fresh()->boss_level);

        foreach ([$this->player, $this->other] as $user) {
            $this->assertSame($user->solarion + 1, $user->fresh()->solarion);
            $this->assertSame($user->experience + 500, $user->fresh()->experience);
        }

        $this->by($this->player)->getJson('/api/enemy')->assertJsonCount(2, 'alliance.levels')->assertJsonPath('boss', null);
        $this->postJson('/api/enemy/boss', ['level' => 2])->assertStatus(400);
        $this->travel(25)->hours();
        $this->by($this->player)->postJson('/api/enemy/boss', ['level' => 2])->assertOk();

        $this->travel(49)->hours();
        config()->set('game.enemy.is_pirate_enabled', false);
        $this->manager->run();
        $this->assertDatabaseHas('alliance_messages', ['event' => 'boss_fled']);
        $this->assertSame(1, $alliance->fresh()->boss_level);

        Alliance::first()->delete();
        $this->assertSame(0, Alliance::count());
    }

    public function testBotHelps()
    {
        foreach (range(1, 22) as $i) {
            $this->planet(60000 + $i * 30);
        }

        $alliance = $this->alliance();
        $bot = app(BotManager::class)->create(3, 1, 1);
        app(AllianceManager::class)->join($bot, $alliance);
        Population::updateOrCreate(['planet_id' => $bot->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => 100]);

        $boss = $this->manager->summonBoss($this->player->fresh(), 1);
        app(BotManager::class)->act($bot->id);
        app(BotManager::class)->act($bot->id);

        $this->assertSame(1, Movement::where('enemy_id', $boss->id)->where('user_id', $bot->id)->count());
    }
}
