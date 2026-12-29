<?php

namespace Tests\Feature\Api;

use App\Game\FairnessManager;
use App\Game\MovementManager;
use App\Game\WarManager;
use App\Models\Alliance;
use App\Models\AllianceMessage;
use App\Models\AllianceWar;
use App\Models\Message;
use App\Models\Movement;
use App\Models\News;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class WarTest extends AdminTestCase
{
    protected $other;

    protected $member;

    protected $own;

    protected $enemy;

    protected $manager;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->manager = app(WarManager::class);
        $this->other = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->member = $this->start(User::factory()->create(['username' => 'ben']), 1200);
        $this->own = Alliance::create(['name' => 'Sternenbund', 'tag' => 'STB', 'is_open' => true]);
        $this->enemy = Alliance::create(['name' => 'Schwarze Flotte', 'tag' => 'SWF', 'is_open' => true]);

        foreach ([[$this->player, $this->own, 2], [$this->other, $this->enemy, 2], [$this->member, $this->enemy, 0]] as [$user, $alliance, $role]) {
            $user->update(['alliance_id' => $alliance->id, 'alliance_role' => $role, 'alliance_joined_at' => now()->subDay(), 'energy' => 10000, 'last_login' => now()]);
        }
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function level(User $user, $level)
    {
        $user->update(['experience' => (int) ceil((($level - 1) / 0.04) ** 2) + 1]);
        $this->assertSame($level, (int) $user->fresh()->level);
    }

    protected function declareWar()
    {
        $this->by($this->player)->postJson("/api/alliance/{$this->enemy->id}/war")->assertOk();

        return AllianceWar::first();
    }

    protected function startWar()
    {
        $this->declareWar();
        $this->travel(25)->hours();
        $this->manager->run();

        return AllianceWar::first();
    }

    protected function fight(User $attacker, User $defender, $quantity = 50, $guards = 2)
    {
        $attacker = $attacker->fresh();
        $planet = $defender->fresh()->capital;
        $unit = Unit::findOrFail(1);

        $planet->populations()->updateOrCreate(['unit_id' => $unit->id], ['quantity' => $guards]);

        $movement = Movement::create([
            'start_id' => $attacker->capital_id, 'end_id' => $planet->id, 'user_id' => $attacker->id,
            'type' => Movement::TYPE_ATTACK, 'ended_at' => now(),
        ]);
        $movement->units()->attach($unit->id, ['quantity' => $quantity]);

        app(MovementManager::class)->finish($movement);
        Movement::query()->delete();

        return $unit->supply;
    }

    public function testDeclare()
    {
        $this->by($this->player)->getJson('/api/alliance/war')->assertOk()
            ->assertJsonPath('war', null)->assertJsonPath('can_declare', true)
            ->assertJsonPath('targets.0.id', $this->enemy->id)->assertJsonPath('targets.0.obstacle', null);
        $this->getJson('/api/alliance/war?q=xyz')->assertJsonCount(0, 'targets');

        $this->by($this->member)->postJson("/api/alliance/{$this->own->id}/war")->assertForbidden();
        $this->by($this->player)->postJson("/api/alliance/{$this->own->id}/war")->assertJsonValidationErrors('alliance');

        $war = $this->declareWar();
        $this->assertFalse($war->isRunning());
        $this->assertEqualsWithDelta(24 * 3600, now()->diffInSeconds($war->started_at), 5);
        $this->assertSame(['war_declared', 'war_declared'], AllianceMessage::orderBy('id')->pluck('event')->all());
        $this->assertSame(3, Message::whereNull('sender_id')->count());
        $this->assertSame(1, News::where('type', 'war')->count());

        $this->by($this->other)->postJson("/api/alliance/{$this->own->id}/war")->assertJsonValidationErrors('alliance');
        $this->getJson('/api/alliance/war')->assertJsonPath('war.enemy.name', '[STB] Sternenbund')->assertJsonPath('war.is_running', false);
        $this->getJson('/api/alliance/message')->assertOk()->assertSee('Sternenbund');
    }

    public function testObstacles()
    {
        $this->level($this->player, 50);
        $this->by($this->player)->postJson("/api/alliance/{$this->enemy->id}/war")->assertJsonValidationErrors('alliance');
        $this->assertSame('weaker', $this->manager->obstacle($this->own, $this->enemy));
        $this->assertNull($this->manager->obstacle($this->enemy, $this->own));

        config(['game.war.is_enabled' => false]);
        $this->by($this->player)->postJson("/api/alliance/{$this->enemy->id}/war")->assertStatus(400);
        $this->assertSame(0, AllianceWar::count());
    }

    public function testBattlesCountOnlyDuringTheWar()
    {
        $this->declareWar();
        $supply = $this->fight($this->player, $this->other);
        $this->assertSame(0, AllianceWar::first()->attacker_points);

        $this->travel(25)->hours();
        $this->manager->run();

        $this->by($this->player)->getJson("/api/planet/{$this->other->capital_id}")->assertJsonPath('is_war', true);

        $this->fight($this->player, $this->member);
        $points = 2 * $supply + WarManager::WIN;
        $this->assertSame($points, AllianceWar::first()->attacker_points);

        // The bonus for the same planet is only paid once a day.
        $this->fight($this->player, $this->member);
        $this->assertSame($points + 2 * $supply, AllianceWar::first()->attacker_points);

        // The defender gets points for the destroyed drones.
        $this->fight($this->player, $this->member, 1, 50);
        $this->assertSame($supply, AllianceWar::first()->defender_points);

        $this->by($this->player)->getJson('/api/alliance/war')
            ->assertJsonPath('war.fighters.0.username', $this->player->username)
            ->assertJsonPath('war.fighters.0.is_own_side', true)
            ->assertJsonPath('war.fighters.1.username', 'ben');
    }

    public function testLateMembersDoNotCount()
    {
        $this->startWar();
        $this->member->update(['alliance_joined_at' => now()]);

        $this->fight($this->player, $this->member);
        $this->assertSame(0, AllianceWar::first()->attacker_points);
        $this->by($this->member)->getJson('/api/alliance/war')->assertJsonPath('may_fight', false);
    }

    public function testStrongPlayersMayAttackDuringTheWar()
    {
        $this->level($this->player, 10);
        config(['game.war.max_factor' => 100]);
        $fairness = app(FairnessManager::class);

        $this->assertSame('weaker', $fairness->blockReason($this->player->fresh(), $this->other->fresh()));
        $this->startWar();
        $this->assertNull($fairness->blockReason($this->player->fresh(), $this->other->fresh()));
    }

    public function testWinnerGetsLoot()
    {
        $war = $this->startWar();
        $this->fight($this->player, $this->member);

        User::query()->update(['energy' => 10000, 'last_energy_changed' => $war->ended_at->copy()->addMinute(), 'last_login' => $war->ended_at]);
        $solarion = $this->player->fresh()->solarion;

        // Newcomers do not pay.
        $this->member->update(['protected_until' => now()->addDays(20)]);

        $this->travelTo($war->ended_at->copy()->addMinute());
        $this->manager->run();
        $war->refresh();

        $this->assertSame('attacker', $war->winner);
        $this->assertSame(1000, $war->loot);
        $this->assertSame(9000, (int) $this->other->fresh()->energy);
        $this->assertSame(10000, (int) $this->member->fresh()->energy);
        $this->assertSame(11500, (int) $this->player->fresh()->energy);
        $this->assertSame($solarion + WarManager::SOLARION, $this->player->fresh()->solarion);
        $this->assertSame(1, News::where('type', 'war_end')->count());

        // Nobody is paid twice.
        $this->manager->run();
        $this->assertSame(11500, (int) $this->player->fresh()->energy);

        $this->by($this->player)->getJson('/api/alliance/war')
            ->assertJsonPath('war', null)->assertJsonPath('can_declare', false)
            ->assertJsonPath('history.0.result', 'won')->assertJsonPath('history.0.loot', 1000);
        $this->by($this->other)->getJson('/api/alliance/war')->assertJsonPath('history.0.result', 'lost');
        $this->assertSame('pause', $this->manager->obstacle($this->own, $this->enemy));

        $this->travel(4)->days();
        $this->assertNull($this->manager->obstacle($this->own, $this->enemy));
    }

    public function testDeserterStillPays()
    {
        $war = $this->startWar();
        $this->fight($this->player, $this->member);
        $this->fight($this->player, $this->member, 1, 50);
        AllianceWar::query()->update(['attacker_points' => 1000]);

        $this->member->fresh()->update(['alliance_id' => null, 'alliance_joined_at' => null, 'last_login' => $war->ended_at, 'energy' => 10000, 'last_energy_changed' => $war->ended_at->copy()->addMinute()]);

        $this->travelTo($war->ended_at->copy()->addMinute());
        $this->manager->run();

        $this->assertSame(9000, (int) $this->member->fresh()->energy);
    }

    public function testDrawAndSurrender()
    {
        $war = $this->startWar();
        $this->by($this->member)->deleteJson('/api/alliance/war')->assertForbidden();

        $this->travelTo($war->ended_at->copy()->addMinute());
        $this->manager->run();
        $this->assertSame(AllianceWar::DRAW, $war->refresh()->winner);
        $this->assertSame(0, $war->loot);

        $this->travel(4)->days();
        $this->by($this->player)->postJson("/api/alliance/{$this->enemy->id}/war")->assertOk();

        // Before the first battle there is nothing to get.
        $this->by($this->other)->deleteJson('/api/alliance/war')->assertOk()->assertJsonPath('history.0.result', 'lost');
        $this->assertSame(0, AllianceWar::latest('id')->first()->loot);
    }

    public function testDissolvedAllianceLoses()
    {
        $war = $this->startWar();
        $this->by($this->player)->deleteJson('/api/alliance')->assertSuccessful();

        $this->assertSame('defender', $war->refresh()->winner);
        $this->assertNull($war->attacker_id);
        $this->assertSame(0, $war->loot);
        $this->by($this->other)->getJson('/api/alliance/war')
            ->assertJsonPath('history.0.result', 'won')->assertJsonPath('history.0.enemy.name', '[STB] Sternenbund');
    }
}
