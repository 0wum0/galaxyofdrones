<?php

namespace Tests\Feature\Api;

use App\Game\AidManager;
use App\Game\AllianceManager;
use App\Game\CompletionManager;
use App\Game\MovementManager;
use App\Game\StationManager;
use App\Models\Alliance;
use App\Models\AllianceTransfer;
use App\Models\AllianceWish;
use App\Models\BattleLog;
use App\Models\Megastructure;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Shield;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class AllianceHelpTest extends AdminTestCase
{
    protected $anna;

    protected $ben;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.default_locale', 'de');
        app()->setLocale('de');
        Queue::fake();

        $this->anna = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->ben = $this->start(User::factory()->create(['username' => 'ben']), 1200);
        $this->player->update(['energy' => 9000]);

        $manager = app(AllianceManager::class);
        $manager->create($this->player->fresh(), ['name' => 'Sternenbund', 'tag' => 'STB', 'description' => '', 'is_open' => true]);
        $manager->join($this->anna->fresh(), Alliance::first());

        User::whereNotNull('alliance_id')->update(['alliance_joined_at' => Carbon::now()->subDays(3), 'energy' => 5000, 'last_energy_changed' => Carbon::now()]);
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    public function testEnergyBetweenMembers()
    {
        $this->by($this->anna)->postJson('/api/alliance/aid/wish', ['energy' => 1500, 'text' => 'Für das Labor'])->assertOk()->assertJsonPath('wishes.0.energy', 1500);

        $this->by($this->player)->getJson('/api/alliance/aid')->assertOk()->assertJsonPath('wishes.0.username', 'anna')->assertJsonPath('left', 2000);
        $this->postJson('/api/alliance/aid/energy', ['username' => 'anna', 'energy' => 1000])->assertOk()->assertJsonPath('wishes.0.received', 1000);
        $this->assertEqualsWithDelta(4000, $this->player->fresh()->energy, 10);
        $this->assertEqualsWithDelta(6000, $this->anna->fresh()->energy, 10);

        // The day has a limit and the wish is over.
        $this->postJson('/api/alliance/aid/energy', ['username' => 'anna', 'energy' => 1001])->assertStatus(422);
        $this->postJson('/api/alliance/aid/energy', ['username' => 'anna', 'energy' => 600])->assertOk();
        $this->assertSame(0, AllianceWish::count());
        $this->assertSame(1600, (int) AllianceTransfer::where('kind', 'energy')->sum('value'));
        $this->assertSame(2, Message::where('recipient_id', $this->anna->id)->where('message', 'like', '%Energie geschickt%')->count());

        $this->postJson('/api/alliance/aid/energy', ['username' => 'ben', 'energy' => 5])->assertNotFound();
        $this->postJson('/api/alliance/aid/energy', ['username' => $this->player->username, 'energy' => 5])->assertStatus(422);
        $this->postJson('/api/alliance/aid/energy', ['username' => 'anna', 'energy' => -5])->assertStatus(422);
        $this->by($this->ben)->getJson('/api/alliance/aid')->assertForbidden();
    }

    public function testNewMembersWait()
    {
        app(AllianceManager::class)->join($this->ben->fresh(), Alliance::first());
        $this->by($this->player)->postJson('/api/alliance/aid/energy', ['username' => 'ben', 'energy' => 5])->assertStatus(422);
        $this->by($this->ben)->postJson('/api/alliance/aid/energy', ['username' => 'anna', 'energy' => 5])->assertStatus(422);
        $this->postJson('/api/alliance/aid/wish', ['energy' => 5])->assertStatus(422);
        $this->postJson('/api/alliance/aid/bank', ['energy' => 5])->assertOk()->assertJsonPath('bank', 5);
    }

    public function testBank()
    {
        $this->by($this->anna)->postJson('/api/alliance/aid/bank', ['energy' => 4000])->assertOk()->assertJsonPath('bank', 4000);
        $this->postJson('/api/alliance/aid/payout', ['username' => 'anna', 'energy' => 100])->assertForbidden();
        $this->postJson('/api/alliance/aid/alert')->assertForbidden();
        $this->putJson('/api/alliance/aid/notice', ['text' => 'x'])->assertForbidden();
        $this->postJson('/api/alliance/aid/circular', ['text' => 'x'])->assertForbidden();

        $this->by($this->player)->postJson('/api/alliance/aid/payout', ['username' => 'anna', 'energy' => 500])->assertOk()->assertJsonPath('bank', 3500);
        $this->postJson('/api/alliance/aid/payout', ['type' => Megastructure::GATE, 'energy' => 1000])->assertOk()->assertJsonPath('bank', 2500);
        $this->assertSame(1000, (int) Megastructure::first()->energy);
        $this->assertEqualsWithDelta(5000, $this->player->fresh()->energy, 10);
        $this->postJson('/api/alliance/aid/payout', ['username' => 'anna', 'energy' => 2600])->assertStatus(422);

        $this->postJson('/api/alliance/aid/alert')->assertOk()->assertJsonPath('bank', 500);
        $this->assertSame(1.15, app(AidManager::class)->defenseFactor($this->anna->fresh()));
        $this->postJson('/api/alliance/aid/alert')->assertStatus(422);

        $this->putJson('/api/alliance/aid/notice', ['text' => 'Heute Abend Boss!'])->assertOk()->assertJsonPath('notice', 'Heute Abend Boss!');
        $this->postJson('/api/alliance/aid/circular', ['text' => 'Alle da?'])->assertOk();
        $this->assertStringContainsString('Alle da?', Message::where('recipient_id', $this->anna->id)->latest('id')->first()->message);
        $this->postJson('/api/alliance/aid/circular', ['text' => 'Alle da?'])->assertStatus(422);
    }

    protected function station($quantity = 50)
    {
        $unit = Unit::where('type', Unit::TYPE_FIGHTER)->first();
        Population::updateOrCreate(['planet_id' => $this->player->capital_id, 'unit_id' => $unit->id], ['quantity' => $quantity]);

        $response = $this->by($this->player)->postJson("/api/alliance/defense/{$this->anna->capital_id}", [
            'planet_id' => $this->player->capital_id, 'quantity' => [$unit->id => $quantity],
        ]);

        return [$unit, $response];
    }

    protected function arrive()
    {
        $movement = Movement::where('type', Movement::TYPE_STATION)->firstOrFail();
        $movement->update(['ended_at' => Carbon::now()->subSecond()]);
        app(CompletionManager::class)->finishExpired(50);

        return $movement->fresh();
    }

    public function testStationAndRecall()
    {
        [$unit, $response] = $this->station();
        $response->assertOk()->assertJsonCount(1, 'own_fleets')->assertJsonPath('own_fleets.0.is_joined', false);
        $this->assertSame(0, (int) Population::where('planet_id', $this->player->capital_id)->where('unit_id', $unit->id)->value('quantity'));

        $fleet = $this->arrive();
        $this->assertTrue($fleet->is_joined);
        $this->assertCount(1, app(StationManager::class)->guards($this->anna->fresh()->capital));
        $this->getJson("/api/alliance/defense/{$this->ben->capital_id}")->assertNotFound();
        $this->by($this->ben)->deleteJson("/api/alliance/defense/{$fleet->id}")->assertForbidden();

        // The owner of the planet can send it home.
        $this->by($this->anna)->deleteJson("/api/alliance/defense/{$fleet->id}")->assertOk();
        $this->assertNull(Movement::find($fleet->id));
        $home = Movement::where('type', Movement::TYPE_SUPPORT)->firstOrFail();
        $this->assertSame([$this->player->id, $this->player->capital_id], [(int) $home->user_id, (int) $home->end_id]);
        $this->assertSame(50, (int) $home->units->sum('pivot.quantity'));
    }

    public function testFleetGoesHomeWithoutAlliance()
    {
        $this->station();
        $fleet = $this->arrive();

        app(AllianceManager::class)->leave($this->anna->fresh());
        app(StationManager::class)->run();

        $this->assertNull(Movement::find($fleet->id));
        $this->assertSame(1, Movement::where('type', Movement::TYPE_SUPPORT)->count());
    }

    public function testGuardsFight()
    {
        [$unit] = $this->station(100);
        $fleet = $this->arrive();

        foreach ([5 => BattleLog::WINNER_DEFENDER, 100000 => BattleLog::WINNER_ATTACKER] as $quantity => $winner) {
            $attack = Movement::create([
                'start_id' => $this->ben->capital_id, 'end_id' => $this->anna->capital_id, 'user_id' => $this->ben->id,
                'type' => Movement::TYPE_ATTACK, 'ended_at' => Carbon::now()->addHour(),
            ]);
            $attack->units()->attach($unit->id, ['quantity' => $quantity]);

            $this->by($this->player)->getJson('/api/alliance/defense')->assertOk()->assertJsonCount(1, 'threats')->assertJsonPath('threats.0.username', 'anna');

            if ($quantity === 5) {
                $this->postJson("/api/alliance/defense/{$attack->id}/call")->assertNotFound();
                $this->by($this->anna)->postJson("/api/alliance/defense/{$attack->id}/call")->assertOk();
                $this->assertSame(1, Message::where('recipient_id', $this->player->id)->where('message', 'like', '%ruft um Hilfe%')->count());
                $this->postJson("/api/alliance/defense/{$attack->id}/call")->assertStatus(422);
            }

            app(MovementManager::class)->finish($attack->fresh());

            $log = BattleLog::latest('id')->first();
            $this->assertSame($winner, (int) $log->winner);
            $this->assertGreaterThanOrEqual(90, (int) $log->defenderUnits->firstWhere('id', $unit->id)->pivot->quantity);
        }

        // Everybody is lost, also the fleet of the ally.
        $this->assertNull(Movement::find($fleet->id));
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->where('message', 'like', '%bis zum Schluss%')->count());
    }

    public function testShield()
    {
        $id = $this->anna->capital_id;
        Shield::query()->delete();
        $this->player->update(['solarion' => 0]);
        $this->by($this->player)->postJson("/api/alliance/defense/{$id}/shield")->assertStatus(422);
        $this->player->update(['solarion' => 50]);
        $this->by($this->player)->postJson("/api/alliance/defense/{$id}/shield")->assertOk();
        $this->assertSame(1, Shield::where('planet_id', $id)->count());
        $this->postJson("/api/alliance/defense/{$id}/shield")->assertStatus(422);
        $this->assertSame(50 - config('game.shield.solarion_count'), (int) $this->player->fresh()->solarion);
    }
}
