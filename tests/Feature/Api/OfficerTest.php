<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Game\MarketManager;
use App\Game\OfficerManager;
use App\Models\Building;
use App\Models\Expedition;
use App\Models\MarketOffer;
use App\Models\Message;
use App\Models\Mission;
use App\Models\Movement;
use App\Models\Officer;
use App\Models\Population;
use App\Models\Research;
use App\Models\Resource;
use App\Models\Shield;
use App\Models\Star;
use App\Models\Stock;
use App\Models\Training;
use App\Models\Unit;
use App\Models\Upgrade;
use App\Models\UserTechnology;

class OfficerTest extends FleetTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->player->update(['solarion' => 60, 'energy' => 0, 'last_energy_changed' => now(), 'production_rate' => 0]);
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

    protected function hire($type, $days = 1, $price = 2, $expiresAt = null)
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
            ->assertJsonPath('solarion', 60)
            ->assertJsonPath('officers.0.is_active', false)
            ->assertJsonPath('offers.4', ['days' => 30, 'price' => 36]);

        $this->hire('energy', 7, 1)->assertStatus(409);
        $this->hire('energy', 2, 2)->assertNotFound();
        $this->hire('unknown')->assertNotFound();

        $until = $this->hire('energy', 7, 12)->assertOk()->assertJsonPath('solarion', 48)->json('officers.0.expires_at');
        $this->assertSame(now()->addDays(7)->toDateTimeString(), $until);

        // The second of two fast taps does not cost anything.
        $this->hire('energy', 7, 12)->assertStatus(409);
        $this->hire('energy', 1, 2, $until)->assertOk()->assertJsonPath('solarion', 46)
            ->assertJsonPath('officers.0.expires_at', now()->addDays(8)->toDateTimeString());

        $this->hire('cargo', 30, 36)->assertOk()->assertJsonPath('solarion', 10);
        $this->hire('cargo', 14, 20, now()->addDays(30)->toDateTimeString())->assertStatus(402);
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

    protected function work($type, array $settings)
    {
        $this->hire($type)->assertOk();
        $this->putJson("/api/officer/{$type}", ['settings' => $settings])->assertOk();
        $this->artisan('officer:run');

        return Officer::where('type', $type)->first();
    }

    protected function place($planet, $type, $level = 1)
    {
        $grid = $planet->grids()->whereNull('building_id')->first();
        $grid->update(['building_id' => Building::where('type', $type)->first()->id, 'level' => $level]);

        return $grid;
    }

    protected function give($unit, $quantity)
    {
        Population::updateOrCreate(['planet_id' => $this->player->capital_id, 'unit_id' => $unit->id], ['quantity' => $quantity]);
        $this->player->units()->syncWithoutDetaching([$unit->id => ['is_researched' => true, 'quantity' => 0]]);
    }

    public function testTrial()
    {
        $this->getJson('/api/officer')->assertJsonPath('officers.2.can_try', true);
        $this->hire('build', 3, 0)->assertStatus(409);
        $this->hire('build', 1, 0)->assertOk()->assertJsonPath('solarion', 60)
            ->assertJsonPath('officers.2.is_active', true)->assertJsonPath('officers.2.can_try', false)
            ->assertJsonPath('officers.3.can_try', true);
        $this->hire('build', 1, 0, now()->addDay()->toDateTimeString())->assertStatus(409);

        $this->travel(2)->days();
        $this->hire('build', 1, 0)->assertStatus(409);
        $this->hire('build')->assertOk()->assertJsonPath('solarion', 58);

        config(['game.officer.has_trial' => false]);
        $this->hire('yard', 1, 0)->assertStatus(409);
    }

    public function testSettings()
    {
        foreach (array_keys(OfficerManager::TYPES) as $type) {
            $this->hire($type)->assertOk();
        }

        $this->putJson('/api/officer/build', ['percent' => 10])->assertStatus(422);
        $this->putJson('/api/officer/energy', ['settings' => ['keep' => 1]])->assertStatus(422);
        $this->putJson('/api/officer/build', ['settings' => ['order' => ['2', ['x'], '1'], 'off' => 'x', 'keep' => -5, 'evil' => 1]])->assertOk()
            ->assertJsonPath('officers.2.settings', ['order' => ['2', '1'], 'off' => [], 'keep' => 0]);
        $this->putJson('/api/officer/guard', ['settings' => ['shield' => true, 'shields' => 99]])->assertOk()
            ->assertJsonPath('officers.4.settings', ['rescue' => true, 'shield' => true, 'shields' => 10]);
        $this->putJson('/api/officer/market', ['settings' => ['rules' => [
            ['side' => 'buy', 'item' => 'resource-1', 'percent' => 9999, 'quantity' => '7'], ['side' => 'sell', 'item' => 'resource-1'], ['side' => 'steal'], 5,
        ]]])->assertOk()->assertJsonPath('officers.7.settings.rules', [['side' => 'buy', 'item' => 'resource-1', 'percent' => 500, 'quantity' => 7]]);
    }

    public function testBuild()
    {
        $capital = $this->player->capital;
        $capital->grids()->update(['building_id' => null, 'level' => null]);
        $mine = $this->place($capital, Building::TYPE_MINER, 2);
        $plant = $this->place($capital, Building::TYPE_PRODUCER);
        $trader = $this->place($capital, Building::TYPE_TRADER);
        $key = fn ($grid) => (string) $grid->building_id;
        $cost = $plant->fresh()->upgradeBuilding()->construction_cost;

        // The first one of the list is worth waiting for, the unwanted ones are not touched.
        $this->player->update(['energy' => $cost + 99]);
        $officer = $this->work('build', ['order' => [$key($plant), $key($mine)], 'off' => [$key($trader)], 'keep' => 100]);
        $this->assertSame(0, $officer->total);
        $this->assertSame(0, Upgrade::count());

        $this->player->fresh()->update(['energy' => $cost + 100]);
        $this->runLater();
        $this->assertSame([$plant->id], Upgrade::pluck('grid_id')->all());
        $this->assertSame(1, $officer->fresh()->total);

        $this->player->fresh()->update(['energy' => 100000000]);
        $this->runLater();
        $this->assertEqualsCanonicalizing([$plant->id, $mine->id], Upgrade::pluck('grid_id')->all());
    }

    public function testYard()
    {
        $capital = $this->player->capital;
        $capital->update(['supply' => 100000]);
        $factory = $this->place($capital, Building::TYPE_TRAINER);
        $this->give($this->fighter, 60);
        $this->fleet($this->player, $this->enemy->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 30]);
        $this->player->update(['energy' => 100000000]);

        $officer = $this->work('yard', ['targets' => [$this->fighter->id => 100, 99999 => 5]]);
        $training = Training::first();
        $this->assertSame([$factory->id, 10], [$training->grid_id, $training->quantity]);
        $this->assertSame(10, $officer->total);

        // What is in the factory counts, too.
        $this->runLater();
        $this->assertSame(1, Training::count());
    }

    public function testGuardShield()
    {
        $capital = $this->player->capital;
        Shield::query()->delete();
        $this->work('guard', ['shield' => true, 'rescue' => false]);
        $movement = $this->fleet($this->enemy, $capital->id, Movement::TYPE_ATTACK, [$this->fighter->id => 5], 1200);

        $this->artisan('officer:run');
        $this->assertSame(0, Shield::count());

        $this->travel(11)->minutes();
        $this->artisan('officer:run');
        $this->artisan('officer:run');
        $this->assertTrue(Shield::sole()->ended_at->gt($movement->ended_at));
        $this->assertSame(57, $this->player->fresh()->solarion);
        $this->assertSame(1, Officer::first()->total);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());
        $this->assertSame(1000, $this->left($capital));
    }

    public function testGuardRescue()
    {
        $capital = $this->player->capital;
        Shield::query()->delete();
        $colony = $this->colony();
        Shield::query()->delete();
        Population::create(['planet_id' => $colony->id, 'unit_id' => $this->transporter()->id, 'quantity' => 1000]);
        $this->work('guard', []);
        $this->fleet($this->enemy, $capital->id, Movement::TYPE_ATTACK, [$this->fighter->id => 5], 1200);
        $this->fleet($this->enemy, $colony->id, Movement::TYPE_OCCUPY, [$this->fighter->id => 5], 1200);

        // The freighters need time, the way from the capital does not.
        $this->artisan('officer:run');
        $this->assertSame([1000, 0], [$this->left($capital), $this->left($colony)]);
        $this->travel(11)->minutes();
        $this->artisan('officer:run');
        $this->assertSame([0, 1000], [$this->left($capital), $this->stored()]);
        $this->assertSame(0, Shield::count());
        $this->assertSame(2, Officer::first()->total);
    }

    public function testResearch()
    {
        $this->player->update(['energy' => 100000000]);
        $unit = $this->player->findAvailableUnits()->first();
        $officer = $this->work('research', ['order' => ['tech-energy', "unit-{$unit->id}"], 'off' => ['resource']]);

        $this->assertSame('energy', UserTechnology::whereNotNull('ended_at')->sole()->type);
        $this->assertTrue(Research::where('researchable_type', Unit::class)->where('researchable_id', $unit->id)->exists());
        $this->assertFalse(Research::where('researchable_type', Resource::class)->exists());
        $this->assertSame(1 + Research::count(), $officer->total);
        $this->assertLessThan(100000000, $this->player->fresh()->energy);

        $count = Research::count();
        $this->runLater(1);
        $this->runLater();
        $this->assertSame($count, Research::count());
    }

    public function testMission()
    {
        $scout = Unit::findByType(Unit::TYPE_SCOUT);
        $this->give($scout, 5);
        $mission = Mission::create(['user_id' => $this->player->id, 'energy' => 500, 'experience' => 5, 'ended_at' => now()->addDay()]);
        $mission->resources()->attach(1, ['quantity' => 400]);
        $large = Mission::create(['user_id' => $this->player->id, 'energy' => 500, 'experience' => 5, 'ended_at' => now()->addDay()]);
        $large->resources()->attach(1, ['quantity' => 5000]);
        $expedition = Expedition::create([
            'user_id' => $this->player->id, 'star_id' => Star::factory()->create()->id, 'solarion' => 1, 'experience' => 5, 'ended_at' => now()->addDay(),
        ]);
        $expedition->units()->attach($scout->id, ['quantity' => 5]);

        $officer = $this->work('mission', ['expeditions' => false]);
        $this->assertSame([$large->id], Mission::pluck('id')->all());
        $this->assertSame(600, $this->left($this->player->capital));
        $this->assertSame(1, Expedition::count());
        $this->assertGreaterThanOrEqual(500, $this->player->fresh()->energy);

        $this->putJson('/api/officer/mission', ['settings' => ['expeditions' => true]])->assertOk();
        $this->runLater();
        $this->assertSame(0, Expedition::count());
        $this->assertSame(2, $officer->fresh()->total);
    }

    public function testMarket()
    {
        config(['game.market.has_delivery' => false]);
        $this->player->update(['energy' => 100000]);
        $this->stock($this->enemy->capital, 5000);
        $market = app(MarketManager::class);
        $value = $market->value(Resource::find(1));
        $cheap = $market->create($this->enemy->fresh(), Resource::find(1), 300, (int) ceil($value * 300));
        $expensive = $market->create($this->enemy->fresh(), Resource::find(1), 300, (int) ceil($value * 900));

        $officer = $this->work('market', ['rules' => [['side' => 'buy', 'item' => 'resource-1', 'percent' => 110, 'quantity' => 1500]]]);
        $this->assertSame([$expensive->id], MarketOffer::pluck('id')->all());
        $this->assertSame(300, $this->stored());
        $this->assertSame(1, $officer->total);

        $this->putJson('/api/officer/market', ['settings' => ['rules' => [['side' => 'sell', 'item' => 'resource-1', 'percent' => 200, 'quantity' => 800]]]])->assertOk();
        $this->runLater();
        $this->runLater();
        $offer = MarketOffer::where('user_id', $this->player->id)->sole();
        $this->assertSame([500, (int) round($value * 1000)], [$offer->quantity, $offer->price]);
        $this->assertSame(800, $this->stored() + $this->left($this->player->capital));
    }

    public function testSupply()
    {
        $capital = $this->player->capital;
        $capital->grids()->update(['building_id' => null]);
        $colony = $this->colony();
        $colony->grids()->update(['building_id' => null]);
        Population::create(['planet_id' => $colony->id, 'unit_id' => $this->transporter()->id, 'quantity' => 1000]);
        $mission = Mission::create(['user_id' => $this->player->id, 'energy' => 500, 'experience' => 5, 'ended_at' => now()->addDay()]);
        $mission->resources()->attach(1, ['quantity' => 1200]);

        // Only what is missing, and without a trade office it lands on the capital.
        $officer = $this->work('supply', []);
        $movement = Movement::sole();
        $this->assertEquals([Movement::TYPE_TRANSPORT, $colony->id, $capital->id], [$movement->type, $movement->start_id, $movement->end_id]);
        $this->assertSame(200, $officer->total);
        $this->runLater();
        $this->assertSame(1, Movement::count());

        $movement->update(['ended_at' => now()]);
        $this->finishAll();
        $this->assertSame(1200, $this->left($capital));
        Movement::query()->update(['ended_at' => now()]);
        $this->finishAll();

        // A full planet helps the power plant.
        $this->build($capital, Building::TYPE_PRODUCER);
        $colony->update(['capacity' => 900]);
        $capital->fresh()->update(['capacity' => 10000]);
        $this->runLater();
        $this->assertSame(400, (int) Movement::sole()->resources->first()->pivot->quantity);
        $this->assertSame(600, $officer->fresh()->total);
    }
}
