<?php

namespace Tests\Feature\Api;

use App\Game\FairnessManager;
use App\Game\MovementManager;
use App\Game\StartManager;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Movement;
use App\Models\News;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class FairnessTest extends AdminTestCase
{
    protected $other;

    protected $manager;

    protected $fighter;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();

        $this->manager = app(FairnessManager::class);
        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderBy('id')->first();
        $this->other = $this->start(User::factory()->create(['username' => 'anna', 'last_login' => now()]), 1100);
        $this->player->update(['energy' => 5000, 'last_login' => now(), 'protected_until' => null]);
        $this->other->update(['protected_until' => null]);

        foreach ([$this->player, $this->other] as $user) {
            $user->capital->shield()->delete();
            $this->fleet($user, 100);
        }

        $this->by($this->player);
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function fleet(User $user, $quantity)
    {
        Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => $quantity]);
    }

    protected function level(User $user, $level)
    {
        $user->update(['experience' => (int) ceil((($level - 1) / 0.04) ** 2) + 1]);
        $this->assertSame($level, (int) $user->fresh()->level);
    }

    protected function attack(User $target, $quantity = 50)
    {
        return $this->postJson("/api/movement/attack/{$target->capital_id}", ['quantity' => [$this->fighter->id => $quantity]]);
    }

    public function testNewcomersCannotBeAttacked()
    {
        $this->manager->start($this->other);

        $this->attack($this->other)->assertForbidden();
        $this->getJson("/api/planet/{$this->other->capital_id}")->assertOk()->assertJsonPath('block_reason', 'newcomer');
        $this->getJson('/api/user/anna')->assertOk()->assertJsonPath('is_newcomer', true);

        $this->travel(15)->days();
        $this->attack($this->other)->assertOk();
    }

    public function testNewcomerProtectionEndsWithLevelAndAttack()
    {
        $this->manager->start($this->player);
        $this->assertTrue($this->manager->isNewcomer($this->player));
        $this->by($this->player)->getJson('/api/fairness')->assertOk()
            ->assertJsonPath('protected_until', now()->addDays(14)->toDateTimeString());
        $this->getJson("/api/planet/{$this->other->capital_id}")->assertJsonPath('ends_protection', true);

        $this->level($this->player, 10);
        $this->assertFalse($this->manager->isNewcomer($this->player->fresh()));

        $this->level($this->player, 1);
        $this->by($this->player)->attack($this->other)->assertOk();
        $this->assertNull($this->player->fresh()->protected_until);
    }

    public function testNewcomerCanTrainWithBots()
    {
        $this->other->forceFill(['is_bot' => true])->save();
        $this->manager->start($this->player);

        $this->by($this->player)->attack($this->other)->assertOk();
        $this->assertNotNull($this->player->fresh()->protected_until);
    }

    public function testFleetReturnsFromNewcomer()
    {
        $this->attack($this->other)->assertOk();
        $this->manager->start($this->other);

        app(MovementManager::class)->finish(Movement::first());

        $this->assertSame(0, BattleLog::count());
        $this->assertSame(1, Movement::count());
    }

    public function testMuchWeakerPlayersCannotBeAttacked()
    {
        $this->level($this->player, 5);
        $this->level($this->other, 2);

        $this->by($this->player)->attack($this->other)->assertForbidden();

        // An answer to an attack is always allowed.
        $battleLog = BattleLog::create([
            'attacker_id' => $this->other->id, 'defender_id' => $this->player->id,
            'start_id' => $this->other->capital_id, 'end_id' => $this->player->capital_id,
            'start_name' => 'a', 'end_name' => 'b', 'type' => BattleLog::TYPE_ATTACK, 'winner' => BattleLog::WINNER_ATTACKER,
        ]);
        $this->assertNull($this->manager->blockReason($this->player->fresh(), $this->other->fresh()));
        $battleLog->delete();

        $this->other->update(['last_login' => now()->subDays(20)]);
        $this->assertNull($this->manager->blockReason($this->player->fresh(), $this->other->fresh()));

        $this->other->update(['last_login' => now()]);
        $this->level($this->player, 4);
        $this->by($this->player)->attack($this->other)->assertOk();
    }

    public function testUpkeep()
    {
        config(['game.fairness.upkeep_free' => 60, 'game.fairness.upkeep_rate' => 1, 'app.speed' => 1]);
        $this->player->update(['production_rate' => 1000, 'last_energy_changed' => now(), 'energy' => 5000]);

        // Units on the way count too.
        $this->attack($this->other, 50)->assertOk();
        $this->manager->run();

        $supply = 100 * $this->fighter->supply;
        $user = $this->player->fresh();
        $this->assertSame($supply, $user->fleet_supply);
        $this->assertSame($supply - 60, $user->upkeep_rate);

        $energy = $user->energy;
        $this->travel(1)->hours();
        $this->assertSame((int) $energy + 1000 - $user->upkeep_rate, (int) $user->fresh()->energy);

        // A part of the production is always left.
        $this->assertSame(500, $this->manager->upkeep(1000000, 1000));

        config(['game.fairness.is_upkeep_enabled' => false]);
        $energy = $user->fresh()->energy;
        $this->manager->run();
        $this->assertSame(0, $user->fresh()->upkeep_rate);
        $this->assertSame((int) $energy, (int) $user->fresh()->energy);
    }

    public function testBountyGrowsAndIsPaid()
    {
        $this->level($this->other, 12);
        $this->level($this->player, 7);

        $this->manager->run();
        $this->manager->run();
        $this->assertSame(1200, $this->other->fresh()->bounty);
        $this->assertSame(0, $this->player->fresh()->bounty);
        $this->assertSame(1, News::where('type', 'wanted')->count());
        $this->assertSame(1, Message::where('recipient_id', $this->other->id)->count());

        $this->travel(25)->hours();
        $this->manager->run();
        $this->assertSame(2400, $this->other->fresh()->bounty);
        $this->assertSame(1, News::where('type', 'wanted')->count());

        $this->by($this->player)->getJson('/api/fairness')->assertOk()
            ->assertJsonPath('wanted.0.username', 'anna')
            ->assertJsonPath('wanted.0.bounty', 2400);

        $this->fleet($this->other, 10);
        $this->fleet($this->player, 5000);
        $this->attack($this->other, 5000)->assertOk();
        $this->player->update(['production_rate' => 0, 'upkeep_rate' => 0]);
        $energy = $this->player->fresh()->energy;
        app(MovementManager::class)->finish(Movement::first());

        $bounty = (int) (10 * $this->fighter->train_cost / 2);
        $this->assertSame(2400 - $bounty, $this->other->fresh()->bounty);
        $this->assertSame($energy + $bounty, $this->player->fresh()->energy);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());
    }

    public function testStartGivesProtection()
    {
        $user = User::factory()->create();
        app(StartManager::class)->start($user, $this->planet(3000));

        $this->assertTrue($this->manager->isNewcomer($user->fresh()));

        config(['game.fairness.protection_days' => 0]);
        $this->manager->start($user);
        $this->assertFalse($this->manager->isNewcomer($user->fresh()));
    }
}
