<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Game\EspionageManager;
use App\Game\MarketManager;
use App\Game\StateManager;
use App\Game\TechnologyManager;
use App\Models\BattleLog;
use App\Models\Building;
use App\Models\Grid;
use App\Models\Mission;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Resource;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserTechnology;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class TechnologyTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();

        User::whereKey($this->player->id)->toBase()->update(['energy' => 10000, 'production_rate' => 0, 'solarion' => 0, 'experience' => 0]);

        Passport::actingAs($this->player->fresh());
    }

    protected function learn(array $levels, $path = null, ?User $user = null)
    {
        $user = $user ?: $this->player;

        foreach ($levels as $type => $level) {
            UserTechnology::updateOrCreate(['user_id' => $user->id, 'type' => $type], ['level' => $level]);
        }

        if ($path) {
            User::whereKey($user->id)->toBase()->update(['technology_path' => $path]);
        }
    }

    protected function manager()
    {
        return app(TechnologyManager::class);
    }

    public function testResearch()
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertStringNotContainsString('messages.', $this->getJson('/api/technology')->assertOk()->getContent());
        }

        $this->postJson('/api/technology/unknown')->assertStatus(400);
        $this->postJson('/api/technology/storage')->assertStatus(400);
        $this->postJson('/api/technology/weapon')->assertStatus(400);
        $this->deleteJson('/api/technology')->assertStatus(400);

        $this->postJson('/api/technology/mining')->assertOk()
            ->assertJsonPath('running.type', 'mining')->assertJsonPath('running.level', 1)->assertJsonPath('running.remaining', 600);
        $this->assertSame(8000, (int) $this->player->fresh()->energy);

        // Only one research at the same time.
        $this->postJson('/api/technology/energy')->assertStatus(400);

        $this->travel(300)->seconds();
        $this->deleteJson('/api/technology')->assertOk()->assertJsonPath('running', null)->assertJsonPath('basics.0.0.level', 0);
        $this->assertSame(9000, (int) $this->player->fresh()->energy);

        $this->postJson('/api/technology/mining')->assertOk();
        $this->travel(601)->seconds();
        $this->deleteJson('/api/technology')->assertStatus(400);

        $this->assertSame(1, app(CompletionManager::class)->finishExpired());
        $this->assertSame(0, app(CompletionManager::class)->finishExpired());

        $technology = UserTechnology::sole();
        $this->manager()->finish($technology);
        $this->assertSame([1, null], [$technology->fresh()->level, $technology->fresh()->ended_at]);
        $this->assertSame(500, (int) $this->player->fresh()->experience);

        $this->postJson('/api/technology/mining')->assertOk()->assertJsonPath('running.level', 2);
        $this->assertSame(2000, (int) $this->player->fresh()->energy);
        $this->deleteJson('/api/technology')->assertOk();

        $this->learn(['mining' => 5]);
        $this->postJson('/api/technology/mining')->assertStatus(400);

        config(['game.technology.is_enabled' => false]);
        $this->postJson('/api/technology/energy')->assertStatus(400);
    }

    public function testNotEnoughEnergy()
    {
        User::whereKey($this->player->id)->toBase()->update(['energy' => 1999]);

        $this->postJson('/api/technology/mining')->assertStatus(400);
        $this->assertSame(0, UserTechnology::count());
    }

    public function testPath()
    {
        $this->learn(['mining' => 5, 'energy' => 4]);
        $this->putJson('/api/technology/path', ['path' => 'warrior'])->assertStatus(400);

        $this->learn(['energy' => 5]);
        $this->putJson('/api/technology/path', ['path' => 'unknown'])->assertStatus(400);
        $this->putJson('/api/technology/path')->assertStatus(422);
        $this->putJson('/api/technology/path', ['path' => 'warrior'])->assertOk()->assertJsonPath('path', 'warrior');

        $this->postJson('/api/technology/plunder')->assertStatus(400);
        $this->postJson('/api/technology/cargo')->assertStatus(400);
        $this->postJson('/api/technology/weapon')->assertOk();

        User::whereKey($this->player->id)->toBase()->update(['solarion' => 9]);
        $this->travel(2)->hours();
        app(CompletionManager::class)->finishExpired();
        $this->assertEquals(1.03, $this->manager()->factor($this->player->fresh(), 'weapon'));

        $this->putJson('/api/technology/path', ['path' => 'trader'])->assertStatus(400);
        User::whereKey($this->player->id)->toBase()->update(['solarion' => 12]);
        $this->putJson('/api/technology/path', ['path' => 'trader'])->assertOk()->assertJsonPath('solarion', 2);

        // The levels are kept, but they do not work.
        $this->assertEquals(1, $this->manager()->factor($this->player->fresh(), 'weapon'));
        $this->assertSame(1, UserTechnology::where('type', 'weapon')->value('level'));
    }

    public function testPlanet()
    {
        $planet = $this->player->capital;
        app(StateManager::class)->syncPlanet($planet);
        Grid::where('planet_id', $planet->id)->whereNull('building_id')->first()->update(['building_id' => 2, 'level' => 3]);
        $before = $planet->fresh();

        $this->learn(['mining' => 5, 'energy' => 5, 'storage' => 4, 'construction' => 5]);
        $this->manager()->sync($this->player->id);
        $after = $planet->fresh();

        $this->assertGreaterThan(0, $before->capacity);
        $this->assertGreaterThan(0, $before->production_rate + $before->mining_rate);
        $this->assertEquals(round($before->capacity * 1.2), $after->capacity);
        $this->assertEquals(round($before->production_rate * 1.2), $after->production_rate);
        $this->assertEquals(round($before->mining_rate * 1.2), $after->mining_rate);
        $this->assertEqualsWithDelta(1 - (1 - $before->construction_time_bonus) * 0.85, $after->construction_time_bonus, 0.0001);
        $this->assertEquals($after->production_rate, $this->player->fresh()->production_rate);
    }

    public function testUnits()
    {
        $this->learn(['engine' => 5, 'training' => 5, 'weapon' => 5, 'armor' => 5, 'plunder' => 5, 'dockyard' => 5, 'jump' => 5, 'sensor' => 5, 'cargo' => 5], 'warrior');

        $units = $this->manager()->tune($this->player->fresh(), Unit::orderBy('id')->get());
        [$transporter, $scout, $fighter] = $units;

        $this->assertEquals([2.3, 100], [$transporter->speed, $transporter->capacity]);
        $this->assertEquals([5.75, 25], [$scout->speed, $scout->detection]);
        $this->assertEquals([28.75, 11.5, 30], [$fighter->attack, $fighter->defense, $fighter->capacity]);
        $this->assertEquals(round($fighter->getRawOriginal('train_time') * 0.6), $fighter->train_time);

        $this->learn([], 'trader');
        $this->manager()->tune($user = $this->player->fresh(), $units);
        $this->assertEquals([150, 25, 20], [$transporter->capacity, $fighter->attack, $fighter->capacity]);

        $this->learn([], 'explorer');
        $this->manager()->tune($this->player->fresh(), $units);
        $this->assertEquals([7.75, 35, 25], [$scout->speed, $scout->detection, $fighter->attack]);

        // Nobody is the owner.
        $this->manager()->tune(null, $units);
        $this->assertEquals([5, 100], [$scout->speed, $transporter->capacity]);
    }

    public function testBattle()
    {
        $enemy = $this->start(User::factory()->create(), 1400);
        $planet = $this->player->capital;

        Grid::where('planet_id', $enemy->capital_id)->update(['building_id' => null, 'level' => null]);

        $fight = function () use ($enemy, $planet) {
            Population::query()->delete();
            Movement::query()->delete();
            // 100 * 25 against 250 * 10.
            Population::create(['planet_id' => $planet->id, 'unit_id' => 3, 'quantity' => 100]);
            Population::create(['planet_id' => $enemy->capital_id, 'unit_id' => 3, 'quantity' => 250]);

            Passport::actingAs($this->player->fresh());
            $this->postJson("/api/movement/attack/{$enemy->capital_id}", ['quantity' => [3 => 100]])->assertOk();
            $this->travel(2)->days();
            app(CompletionManager::class)->finishExpired();

            return (int) Population::where('planet_id', $enemy->capital_id)->value('quantity');
        };

        $this->assertSame(0, $fight());

        $this->learn(['armor' => 5], 'warrior', $enemy);
        $this->assertGreaterThan(0, $fight());

        $this->learn(['weapon' => 5], 'warrior');
        $this->assertSame(0, $fight());
    }

    public function testTradeAndRewards()
    {
        $this->learn(['contract' => 5, 'network' => 2, 'refinery' => 5], 'trader');
        $user = $this->player->fresh();

        $this->assertSame([1000, 950], [app(MarketManager::class)->income(1000, $user), app(MarketManager::class)->income(1000)]);
        $this->assertSame(config('game.market.offer_limit') + 4, app(MarketManager::class)->offerLimit($user));
        $this->getJson('/api/market')->assertOk()->assertJsonPath('offer_limit', config('game.market.offer_limit') + 4);
    }

    public function testRefineryAndFieldwork()
    {
        $grid = Grid::where('planet_id', $this->player->capital_id)->whereNull('building_id')->first();
        $grid->update(['building_id' => Building::where('type', Building::TYPE_PRODUCER)->value('id'), 'level' => 1]);
        Stock::updateOrCreate(['planet_id' => $this->player->capital_id, 'resource_id' => 1], ['quantity' => 100, 'last_quantity_changed' => now()]);
        $resource = Resource::find(1);

        $this->learn(['refinery' => 5, 'fieldwork' => 5], 'trader');
        User::whereKey($this->player->id)->toBase()->update(['energy' => 0, 'production_rate' => 0]);
        Passport::actingAs($this->player->fresh());

        $this->assertEquals($resource->efficiency * 1.2, $this->getJson("/api/producer/{$grid->id}")->assertOk()->json('resources.0.efficiency'));
        $this->postJson("/api/producer/{$grid->id}/1", ['quantity' => 100])->assertOk();
        $this->assertSame((int) round(100 * $resource->efficiency * 1.2), (int) $this->player->fresh()->energy);

        $mission = Mission::create(['user_id' => $this->player->id, 'energy' => 100, 'experience' => 200, 'ended_at' => Carbon::now()->addHour()]);
        $this->getJson('/api/mission')->assertJsonPath('missions.0.energy', 100);

        $this->learn([], 'explorer');
        User::whereKey($this->player->id)->toBase()->update(['energy' => 0]);
        Passport::actingAs($this->player->fresh());
        $this->getJson('/api/mission')->assertJsonPath('missions.0.energy', 130)->assertJsonPath('missions.0.experience', 260);
        $this->postJson("/api/mission/{$mission->id}")->assertOk();
        $this->assertSame([130, 260], [(int) $this->player->fresh()->energy, (int) $this->player->fresh()->experience]);
    }

    public function testTree()
    {
        $types = array_keys(TechnologyManager::TECHNOLOGIES);
        $this->assertCount(30, $types);

        $all = array_merge(TechnologyManager::BASICS, ...array_column(TechnologyManager::PATHS, 1));
        $this->assertEqualsCanonicalizing($types, array_merge(...$all));

        foreach ($all as [$first, $second, $third]) {
            $this->assertSame([null, $first, $second], array_map([TechnologyManager::class, 'parentOf'], [$first, $second, $third]));
        }

        $this->learn(['mining' => 2, 'storage' => 1]);
        $this->postJson('/api/technology/vault')->assertStatus(400);
        $this->learn(['storage' => 2]);
        $this->postJson('/api/technology/vault')->assertOk()->assertJsonPath('running.type', 'vault');
    }

    public function testLaboratory()
    {
        $this->learn(['laboratory' => 5]);
        $this->getJson('/api/technology')->assertOk()->assertJsonPath('basics.0.0.time', 510);
        $this->postJson('/api/technology/mining')->assertOk()->assertJsonPath('running.remaining', 510);

        // Everything comes back right after the start.
        $this->deleteJson('/api/technology')->assertOk();
        $this->assertSame(10000, (int) $this->player->fresh()->energy);

        $unit = $this->player->fresh()->findAvailableUnits()->sortBy('research_cost')->first();
        User::whereKey($this->player->id)->toBase()->update(['energy' => 1000000]);
        Passport::actingAs($this->player->fresh());

        $time = (int) round($unit->getRawOriginal('research_time') * 0.85);
        $this->assertSame($time, collect($this->getJson('/api/research')->json('units'))->firstWhere('id', $unit->id)['research_time']);
        $this->postJson("/api/research/{$unit->id}")->assertOk();
        $this->assertEquals($time, collect($this->getJson('/api/research')->json('units'))->firstWhere('id', $unit->id)['remaining']);
        $this->deleteJson("/api/research/{$unit->id}")->assertOk();
        $this->assertSame(1000000, (int) $this->player->fresh()->energy);
    }

    public function testPurchase()
    {
        $grid = Grid::where('planet_id', $this->player->capital_id)->whereNull('building_id')->where('type', Grid::TYPE_PLAIN)->first();
        $cost = $grid->constructionBuildings()->keyBy('id');
        $this->learn(['purchase' => 5], 'trader');
        Passport::actingAs($this->player->fresh());

        $building = $grid->fresh()->constructionBuildings()->first();
        $this->assertEquals(round($cost[$building->id]->construction_cost * 0.9), $building->construction_cost);

        $this->postJson("/api/construction/{$grid->id}/{$building->id}")->assertOk();
        $this->assertEquals(10000 - $building->construction_cost, $this->player->fresh()->energy);

        // Nobody earns energy with it.
        $this->deleteJson("/api/construction/{$grid->id}")->assertOk();
        $this->assertSame(10000, (int) $this->player->fresh()->energy);
    }

    public function testPlanetProtection()
    {
        $planet = $this->player->capital;
        app(StateManager::class)->syncPlanet($planet);
        $before = $planet->fresh();

        $this->learn(['hangar' => 5, 'fortress' => 5]);
        $this->manager()->sync($this->player->id);
        $after = $planet->fresh();

        $this->assertEquals(round($before->supply * 1.15), $after->supply);
        $this->assertEqualsWithDelta((1 + $before->defense_bonus) * 1.15 - 1, $after->defense_bonus, 0.0001);

        $scout = Unit::where('type', Unit::TYPE_SCOUT)->first();
        Population::create(['planet_id' => $planet->id, 'unit_id' => $scout->id, 'quantity' => 100]);
        $detection = app(EspionageManager::class)->detection($planet->fresh());
        $this->learn(['counter' => 5]);
        $this->assertEqualsWithDelta($detection * 1.3, app(EspionageManager::class)->detection($planet->fresh()), 1);
    }

    public function testVaultAndRecovery()
    {
        $enemy = $this->start(User::factory()->create(), 1400);
        Grid::where('planet_id', $enemy->capital_id)->update(['building_id' => null, 'level' => null]);

        $fight = function () use ($enemy) {
            Population::query()->delete();
            Movement::query()->delete();
            Stock::where('planet_id', $enemy->capital_id)->delete();
            Stock::create(['planet_id' => $enemy->capital_id, 'resource_id' => 1, 'quantity' => 1000, 'last_quantity_changed' => now()]);
            Population::create(['planet_id' => $this->player->capital_id, 'unit_id' => 3, 'quantity' => 1000]);
            Population::create(['planet_id' => $enemy->capital_id, 'unit_id' => 3, 'quantity' => 1000]);

            Passport::actingAs($this->player->fresh());
            $this->postJson("/api/movement/attack/{$enemy->capital_id}", ['quantity' => [3 => 1000]])->assertOk();
            $this->travel(2)->days();
            app(CompletionManager::class)->finishExpired();

            $battleLog = BattleLog::latest('id')->first();

            return [(int) $battleLog->attackerUnits()->first()->pivot->losses, (int) $battleLog->resources()->first()->pivot->losses];
        };

        [$losses, $loot] = $fight();
        $this->assertGreaterThan(100, $losses);
        $this->assertSame(1000, $loot);

        $this->learn(['vault' => 5], null, $enemy);
        $this->learn(['recovery' => 5], 'warrior');

        [$saved, $loot] = $fight();
        $this->assertEqualsWithDelta($losses * 0.8, $saved, 1);
        $this->assertSame(800, $loot);
    }

    public function testSpeed()
    {
        $this->learn(['convoy' => 5, 'assault' => 5], 'warrior');
        $units = Unit::orderBy('id')->get();
        [$transporter, $scout, $fighter] = $units;
        $speed = [$transporter->speed, $scout->speed, $fighter->speed];

        $this->manager()->tune($this->player->fresh(), $units);
        $this->assertEquals([$speed[0], $speed[1], round($speed[2] * 1.2, 2)], [$transporter->speed, $scout->speed, $fighter->speed]);

        $this->learn([], 'trader');
        $this->manager()->tune($this->player->fresh(), $units);
        $this->assertEquals([round($speed[0] * 1.3, 2), $speed[2]], [$transporter->speed, $fighter->speed]);
    }

    public function testAdmin()
    {
        $this->actingAs($this->admin);
        $this->learn(['mining' => 1]);
        $technology = UserTechnology::sole();

        foreach (['', '/neu', "/{$technology->id}"] as $path) {
            $this->get("/admin/technologien{$path}")->assertOk();
        }

        $this->submit('technologien', $technology->id, ['level' => 4])->assertSessionHasNoErrors();
        $this->assertSame(4, $technology->fresh()->level);

        $this->submit('spieler', $this->player->id, ['technology_path' => 'explorer'])->assertSessionHasNoErrors();
        $this->assertSame('explorer', $this->player->fresh()->technology_path);
    }
}
