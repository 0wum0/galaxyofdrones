<?php

namespace Tests\Feature\Api;

use App\Game\FairnessManager;
use App\Game\MovementManager;
use App\Game\VacationManager;
use App\Models\BattleLog;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class VacationTest extends AdminTestCase
{
    protected $other;

    protected $fighter;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();

        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderBy('id')->first();
        $this->other = $this->start(User::factory()->create(['username' => 'anna', 'last_login' => now()]), 1100);

        foreach ([$this->player, $this->other] as $user) {
            $user->update(['protected_until' => null, 'last_login' => now(), 'production_rate' => 3600, 'last_energy_changed' => now()]);
            $user->capital->shield()->delete();
            Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => 100]);
        }
    }

    protected function go(User $user, $days = 5)
    {
        return $this->actingAs($user->fresh())->postJson('/urlaub', ['days' => $days]);
    }

    protected function attack(User $user, User $target)
    {
        Passport::actingAs($user->fresh());

        return $this->postJson("/api/movement/attack/{$target->capital_id}", ['quantity' => [$this->fighter->id => 50]]);
    }

    public function testNothingIsProduced()
    {
        $stock = $this->other->capital->stocks()->where('resource_id', $this->other->capital->resource_id)->first();

        $this->other->capital->update(['mining_rate' => 60]);
        $this->other->fresh()->update(['production_rate' => 3600, 'upkeep_rate' => 0, 'energy' => 1000, 'last_energy_changed' => now()]);
        $energy = 1000;
        $this->travel(1)->hours();
        $this->go($this->other)->assertOk()->assertJsonPath('url', route('vacation'));

        $quantity = $stock?->fresh()->quantity;
        $this->assertEquals($energy + 3600, $this->other->fresh()->energy);

        $this->travel(4)->days();
        $this->assertEquals($energy + 3600, $this->other->fresh()->energy);
        $this->assertEquals($quantity, $stock?->fresh()->quantity);

        // It ends without any help, and only the time after it counts.
        $this->travel(1)->days();
        $this->travel(1)->hours();
        $this->assertFalse($this->other->fresh()->isOnVacation());
        $this->assertEquals($energy + 7200, $this->other->fresh()->energy);
    }

    public function testPlanetsAreProtected()
    {
        $this->go($this->other)->assertOk();

        $this->attack($this->player, $this->other)->assertForbidden();
        $this->getJson("/api/planet/{$this->other->capital_id}")->assertOk()->assertJsonPath('block_reason', 'vacation');
        $this->getJson('/api/user/anna')->assertOk()->assertJsonPath('is_on_vacation', true);

        $this->travel(6)->days();
        $this->player->update(['last_login' => now()]);
        $this->attack($this->player, $this->other)->assertOk();
    }

    public function testFleetsTurnBack()
    {
        $this->attack($this->player, $this->other)->assertOk();
        $this->other->update(['vacation_started_at' => now(), 'vacation_until' => now()->addDays(3)]);

        app(MovementManager::class)->finish(Movement::first());

        $this->assertSame(0, BattleLog::count());
        $this->assertSame(1, Movement::count());
    }

    public function testObstacles()
    {
        foreach ([1, 31, 'x'] as $days) {
            $this->go($this->other, $days)->assertStatus(422);
        }

        $this->attack($this->player, $this->other)->assertOk();
        $this->go($this->player)->assertStatus(422)->assertJsonPath('errors.days.0', trans('messages.vacation.has_fleets'));
        $this->go($this->other)->assertStatus(422)->assertJsonPath('errors.days.0', trans('messages.vacation.is_threatened'));

        app(MovementManager::class)->finish(Movement::first());
        Movement::query()->delete();
        $this->go($this->player)->assertStatus(422)->assertJsonPath('errors.days.0', trans('messages.vacation.has_attacked', ['hours' => 24]));
        $this->go($this->other)->assertOk();

        $this->travel(25)->hours();
        config(['game.vacation.is_enabled' => false]);
        $this->go($this->player)->assertStatus(422);
        config(['game.vacation.is_enabled' => true]);
        $this->go($this->player)->assertOk();
    }

    public function testGameIsLockedUntilTheReturn()
    {
        $this->go($this->other)->assertOk();
        $this->actingAs($this->other->fresh());

        $this->get('/')->assertRedirect(route('vacation'));
        $this->get('/urlaub')->assertOk()->assertDontSee(trans('messages.vacation.end'));
        $this->delete('/urlaub');
        $this->assertTrue($this->other->fresh()->isOnVacation());

        Passport::actingAs($this->other->fresh());
        $this->getJson('/api/user')->assertForbidden();

        $this->travel(2)->days();
        $this->actingAs($this->other->fresh());
        $this->get('/urlaub')->assertOk()->assertSee(trans('messages.vacation.end'));
        $this->delete('/urlaub')->assertRedirect(route('home'));
        $this->assertFalse($this->other->fresh()->isOnVacation());

        $this->actingAs($this->other->fresh())->get('/')->assertOk();
        $this->get('/urlaub')->assertRedirect(route('home'));

        // The next vacation has to wait.
        $this->go($this->other)->assertStatus(422);
        $this->travel(8)->days();
        $this->go($this->other)->assertOk();
    }

    public function testReminder()
    {
        $this->go($this->other, 3)->assertOk();
        $manager = app(VacationManager::class);

        $this->assertSame(0, $manager->run());
        $this->travel(49)->hours();
        $this->artisan('vacation:run')->assertExitCode(0);
        $this->assertSame(0, $manager->run());
        $this->assertSame(1, Message::where('recipient_id', $this->other->id)->count());
    }

    public function testFairnessKnowsTheReason()
    {
        $this->go($this->other)->assertOk();

        $this->assertSame('vacation', app(FairnessManager::class)->blockReason($this->player->fresh(), $this->other->fresh()));
    }
}
