<?php

namespace Tests\Feature\Api;

use App\Game\MovementManager;
use App\Game\StartManager;
use App\Models\BattleLog;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class ForecastTest extends AdminTestCase
{
    protected $other;

    protected $fighter;

    protected $scout;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();

        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderBy('id')->first();
        $this->scout = Unit::where('type', Unit::TYPE_SCOUT)->orderBy('id')->first();
        $this->other = $this->start(User::factory()->create(['username' => 'anna', 'last_login' => now()]), 1100);

        foreach ([$this->player, $this->other] as $user) {
            $user->update(['protected_until' => null]);
            $user->capital->shield()->delete();
            $this->fleet($user, $this->fighter, 100);
        }

        $this->fleet($this->player, $this->scout, 50);
        Passport::actingAs($this->player->fresh());
    }

    protected function fleet(User $user, Unit $unit, $quantity)
    {
        Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $unit->id], ['quantity' => $quantity]);
    }

    protected function forecast($quantity = null)
    {
        return $this->getJson("/api/movement/attack/{$this->other->capital_id}/forecast".($quantity ? "?quantity[{$this->fighter->id}]={$quantity}" : ''));
    }

    protected function scouted()
    {
        $this->postJson("/api/movement/scout/{$this->other->capital_id}", ['quantity' => 50, 'unit_id' => $this->scout->id])->assertOk();
        app(MovementManager::class)->finish(Movement::where('type', Movement::TYPE_SCOUT)->first());
        Movement::query()->delete();
    }

    public function testNeedsAReport()
    {
        $this->forecast(10)->assertOk()->assertExactJson(['report' => null]);

        $this->scouted();
        $this->forecast(10)->assertOk()->assertJsonPath('report.is_scout', true);

        // The report is too old.
        $this->travel(49)->hours();
        $this->forecast(10)->assertOk()->assertExactJson(['report' => null]);
    }

    public function testDoesNotTellSecrets()
    {
        $this->scouted();
        $defense = $this->forecast()->assertOk()->assertJsonPath('result', null)->json('defense');

        // The player cannot know the new fleet.
        $this->fleet($this->other, $this->fighter, 100000);
        $this->forecast(10)->assertJsonPath('defense', $defense);

        $battleLog = BattleLog::first();
        $battleLog->update(['winner' => BattleLog::WINNER_DEFENDER]);
        $this->forecast(10)->assertExactJson(['report' => null]);

        $battleLog->update(['winner' => BattleLog::WINNER_ATTACKER, 'attacker_id' => $this->other->id]);
        $this->forecast(10)->assertExactJson(['report' => null]);
    }

    public function testResultMatchesTheBattle()
    {
        $this->scouted();
        $quantity = 80;

        foreach ([[1, 'lose'], [100000, 'win']] as [$count, $result]) {
            $this->forecast($count)->assertOk()->assertJsonPath('result', $result);
        }

        $forecast = $this->forecast($quantity)->json();

        $this->postJson("/api/movement/attack/{$this->other->capital_id}", ['quantity' => [$this->fighter->id => $quantity]])->assertOk();
        app(MovementManager::class)->finish(Movement::first());

        $battleLog = BattleLog::latest('id')->first();
        $this->assertEquals($forecast['losses'][0], $battleLog->attackerUnits()->sum('losses'));
        $this->assertEquals($forecast['enemy_losses'][1], $battleLog->defenderUnits()->sum('losses'));
        $this->assertEquals($forecast['loot'], $battleLog->resources()->sum('losses'));

        // The own attack is the newest report.
        $this->forecast(10)->assertJsonPath('report.is_scout', false);
    }

    public function testChecksInputAndSetting()
    {
        $this->forecast(-1)->assertStatus(422);
        $this->getJson("/api/movement/attack/{$this->player->capital_id}/forecast")->assertNotFound();

        config(['game.forecast.is_enabled' => false]);
        $this->forecast(1)->assertNotFound();
    }

    public function testLexicon()
    {
        $data = $this->getJson('/api/lexicon')->assertOk()->json();

        $this->assertCount(Unit::count(), $data['units']);
        $this->assertNotEmpty($data['buildings']);
        $this->assertNotEmpty($data['resources']);

        $units = collect($data['units'])->keyBy('id');
        $falcon = Unit::all()->firstWhere('name.en', 'Falcon');
        $viking = Unit::all()->firstWhere('name.en', 'Viking');

        $this->assertContains($viking->id, array_column($units[$falcon->id]['beats'], 'id'));
        $this->assertNotContains($falcon->id, array_column($units[$viking->id]['beats'], 'id'));
        $this->assertArrayNotHasKey('beats', $units[$this->scout->id]);

        foreach (array_merge(...array_values($data)) as $item) {
            $this->assertStringNotContainsString('messages.', $item['role']);
        }
    }
}
