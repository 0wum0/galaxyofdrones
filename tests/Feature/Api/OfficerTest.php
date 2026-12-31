<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Models\Building;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Officer;
use App\Models\Population;
use App\Models\Stock;

class OfficerTest extends FleetTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->player->update(['solarion' => 30, 'energy' => 0, 'last_energy_changed' => now(), 'production_rate' => 0]);
        $this->player->capital->update(['mining_rate' => 0, 'capacity' => 10000]);
        $this->stock($this->player->capital, 1000);
        $this->by($this->player);
    }

    protected function stock($planet, $quantity)
    {
        return Stock::updateOrCreate(['planet_id' => $planet->id, 'resource_id' => 1], ['quantity' => $quantity, 'last_quantity_changed' => now()]);
    }

    protected function build($planet, $type)
    {
        $planet->grids()->whereNull('building_id')->first()->update(['building_id' => Building::where('type', $type)->first()->id, 'level' => 1]);
    }

    protected function hire($type, $days = 1, $price = 1, $expiresAt = null)
    {
        return $this->postJson("/api/officer/{$type}", ['days' => $days, 'price' => $price, 'expires_at' => $expiresAt]);
    }

    protected function runLater($minutes = 15)
    {
        $this->travel($minutes)->minutes();
        $this->artisan('officer:run');
    }

    protected function left($planet)
    {
        return (int) Stock::where('planet_id', $planet->id)->where('resource_id', 1)->toBase()->value('quantity');
    }

    protected function stored()
    {
        return (int) $this->player->resources()->where('resource_id', 1)->first()->pivot->quantity;
    }

    protected function colony()
    {
        $colony = $this->planet(1200);
        $this->player->occupy($colony);
        $colony = $colony->fresh();
        $colony->update(['mining_rate' => 0, 'capacity' => 10000]);
        $this->build($colony, Building::TYPE_TRADER);
        $this->stock($colony, 1000);

        return $colony;
    }

    public function testHire()
    {
        $this->getJson('/api/officer')->assertOk()
            ->assertJsonPath('solarion', 30)
            ->assertJsonPath('officers.0.is_active', false)
            ->assertJsonPath('offers.4', ['days' => 30, 'price' => 18]);

        $this->hire('energy', 7, 1)->assertStatus(409);
        $this->hire('energy', 2, 2)->assertNotFound();
        $this->hire('unknown')->assertNotFound();

        $until = $this->hire('energy', 7, 6)->assertOk()->assertJsonPath('solarion', 24)->json('officers.0.expires_at');
        $this->assertSame(now()->addDays(7)->toDateTimeString(), $until);

        // The second of two fast taps does not cost anything.
        $this->hire('energy', 7, 6)->assertStatus(409);
        $this->hire('energy', 1, 1, $until)->assertOk()->assertJsonPath('solarion', 23)
            ->assertJsonPath('officers.0.expires_at', now()->addDays(8)->toDateTimeString());

        $this->hire('cargo', 30, 18)->assertOk()->assertJsonPath('solarion', 5);
        $this->hire('cargo', 14, 10, now()->addDays(30)->toDateTimeString())->assertStatus(402);
    }

    public function testShare()
    {
        $this->putJson('/api/officer/energy', ['percent' => 40])->assertNotFound();
        $this->hire('energy')->assertOk();
        $this->putJson('/api/officer/energy', ['percent' => 101])->assertStatus(422);
        $this->putJson('/api/officer/energy', ['percent' => 80])->assertOk()->assertJsonPath('officers.0.percent', 80);

        // Together they never take more than everything.
        $this->hire('cargo')->assertOk()->assertJsonPath('officers.0.percent', 50)->assertJsonPath('officers.1.percent', 50);
        $this->putJson('/api/officer/cargo', ['percent' => 70])->assertOk()
            ->assertJsonPath('officers.0.percent', 30)->assertJsonPath('officers.1.percent', 70);
    }

    public function testEnergy()
    {
        $capital = $this->player->capital;
        $this->hire('energy')->assertOk();

        // There is no power plant.
        $this->artisan('officer:run');
        $this->assertSame(1000, $this->left($capital));

        $this->build($capital, Building::TYPE_PRODUCER);
        $this->runLater();
        $this->assertSame(500, $this->left($capital));

        $officer = Officer::first();
        $this->assertGreaterThan(0, $officer->total);
        // The planet itself makes some energy, too.
        $this->assertEqualsWithDelta($officer->total, $this->player->fresh()->energy, 30);

        // The rest stays on the planet, only the new resources count.
        $this->runLater();
        $this->assertSame(500, $this->left($capital));
        $this->stock($capital, 700);
        $this->artisan('officer:run');
        $this->assertSame(700, $this->left($capital));
        $this->runLater();
        $this->assertSame(600, $this->left($capital));

        // A full storage is not a reason to stop.
        $capital->update(['capacity' => 600]);
        $this->runLater();
        $this->assertSame(300, $this->left($capital));

        $this->player->resources()->updateExistingPivot(1, ['is_researched' => false]);
        $capital->update(['capacity' => 10000]);
        $this->stock($capital, 900);
        $this->runLater();
        $this->assertSame(900, $this->left($capital));
    }

    public function testCapital()
    {
        $capital = $this->player->capital;
        $this->build($capital, Building::TYPE_TRADER);
        $this->build($capital, Building::TYPE_PRODUCER);
        $this->hire('cargo')->assertOk();
        $this->hire('energy')->assertOk();
        $this->putJson('/api/officer/cargo', ['percent' => 60])->assertOk();

        $this->artisan('officer:run');

        $this->assertSame(600, $this->stored());
        $this->assertSame(0, $this->left($capital));
        $this->assertSame(600, Officer::where('type', 'cargo')->first()->total);
        $this->assertSame(0, Movement::count());
    }

    public function testColony()
    {
        $this->player->capital->grids()->update(['building_id' => null]);
        $colony = $this->colony();
        $transporter = $this->transporter();
        $this->hire('cargo')->assertOk();
        $this->getJson('/api/officer')->assertJsonFragment(['id' => $colony->id, 'has_freighters' => false, 'cargo' => true]);

        // The share waits for a freighter.
        $this->artisan('officer:run');
        $this->assertSame(1000, $this->left($colony));
        $this->assertSame(0, Movement::count());

        $freighters = (int) ceil(300 / $transporter->capacity);
        Population::create(['planet_id' => $colony->id, 'unit_id' => $transporter->id, 'quantity' => $freighters]);
        $first = min(500, $freighters * $transporter->capacity);

        $this->runLater();
        $this->assertSame(1000 - $first, $this->left($colony));
        $movement = Movement::first();
        $this->assertEquals([Movement::TYPE_TRADE, $colony->id, $this->player->capital_id], [$movement->type, $movement->start_id, $movement->end_id]);

        // Nobody flies until the freighters are back.
        $movement->update(['ended_at' => now()->addDay()]);
        $this->runLater();
        $this->assertSame(1, Movement::count());
        $movement->update(['ended_at' => now()]);
        app(CompletionManager::class)->finishExpired(100);
        $this->assertSame($first, $this->stored());

        // The way back.
        Movement::query()->update(['ended_at' => now()]);
        app(CompletionManager::class)->finishExpired(100);

        $this->runLater();
        $this->assertSame(max(500, 1000 - 2 * $first), $this->left($colony));
        $this->getJson('/api/officer')->assertJsonFragment(['id' => $colony->id, 'has_freighters' => true]);
    }

    public function testEnd()
    {
        $capital = $this->player->capital;
        $this->build($capital, Building::TYPE_PRODUCER);
        $this->hire('energy')->assertOk();
        $this->travel(25)->hours();

        $this->artisan('officer:run');
        $this->artisan('officer:run');

        $this->assertSame(1000, $this->left($capital));
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());
        $this->getJson('/api/officer')->assertJsonPath('officers.0.is_active', false)->assertJsonPath('officers.0.expires_at', null);
        $this->hire('energy')->assertOk()->assertJsonPath('officers.0.expires_at', now()->addDay()->toDateTimeString());
    }

    public function testVacation()
    {
        $capital = $this->player->capital;
        $this->build($capital, Building::TYPE_PRODUCER);
        $this->hire('energy')->assertOk();
        $this->player->update(['vacation_until' => now()->addDays(3)]);
        $this->artisan('officer:run');
        $end = Officer::first()->expires_at;

        $this->runLater();
        $this->assertSame(1000, $this->left($capital));
        $this->assertEquals($end->addMinutes(15), Officer::first()->expires_at);
    }

    public function testDisabled()
    {
        $this->hire('energy')->assertOk();
        config(['game.officer.is_enabled' => false]);

        $this->getJson('/api/officer')->assertNotFound();
        $this->hire('cargo')->assertNotFound();
        $this->artisan('officer:run')->assertSuccessful();
        $this->assertNull(Officer::first()->last_run_at);
    }
}
