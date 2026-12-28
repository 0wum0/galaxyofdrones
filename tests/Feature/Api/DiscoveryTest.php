<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Game\DiscoveryManager;
use App\Game\FleetManager;
use App\Models\Message;
use App\Models\Movement;
use App\Models\News;
use App\Models\Planet;
use App\Models\Population;
use App\Models\Sector;
use App\Models\Unit;
use App\Models\UnitDesign;
use App\Models\User;
use App\Models\Wormhole;
use App\Models\Wreck;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class DiscoveryTest extends AdminTestCase
{
    protected $fighter;

    protected $transporter;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();

        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderByDesc('attack')->first();
        $this->transporter = Unit::findByType(Unit::TYPE_TRANSPORTER);
        $this->ships($this->player, $this->transporter, 10);
        $this->ships($this->player, $this->fighter, 200);
    }

    protected function ships(User $user, Unit $unit, $quantity)
    {
        Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $unit->id], ['quantity' => $quantity]);
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function finishAll()
    {
        app(CompletionManager::class)->finishExpired(100);
    }

    protected function arrive(Movement $movement)
    {
        $this->travelTo($movement->ended_at->copy()->addSecond());
        $this->finishAll();
    }

    protected function wreck(array $values = [])
    {
        return Wreck::create($values + [
            'x' => 1200, 'y' => 1000, 'resources' => [1 => 1500], 'has_blackbox' => false, 'ended_at' => now()->addDay(),
        ]);
    }

    protected function salvage(User $user, Wreck $wreck, array $quantity)
    {
        return $this->by($user)->postJson("/api/discovery/wreck/{$wreck->id}", ['planet_id' => $user->capital_id, 'quantity' => $quantity]);
    }

    protected function features(User $user, $bounds = '0,0,16384,16384')
    {
        return collect($this->by($user)->getJson("/api/starmap/geo-json/9/{$bounds}")->assertOk()->json('features'));
    }

    public function testRunCreatesTheWorld()
    {
        // Asteroids appear at random, they have their own test.
        config(['game.discovery.asteroid_count' => 0]);
        $this->start(User::factory()->create(), 60000);
        User::query()->update(['last_login' => now()]);

        $this->artisan('discovery:run')->assertSuccessful();

        $capital = $this->player->capital;
        $near = Sector::all()->filter(fn ($sector) => hypot($sector->x - $capital->x, $sector->y - $capital->y) <= DiscoveryManager::NEAR);
        $this->assertEqualsCanonicalizing(Sector::TYPES, $near->pluck('type')->unique()->all());
        $this->assertFalse(Sector::all()->contains(fn ($sector) => $sector->contains($capital->x, $capital->y)));

        $this->assertSame(1, Wormhole::count());
        $wormhole = Wormhole::sole();
        $this->assertGreaterThan(50000, hypot($wormhole->x - $wormhole->end_x, $wormhole->y - $wormhole->end_y));
        $this->assertSame('wormhole', News::sole()->type);
        $this->assertStringNotContainsString(':', str_replace(' : ', '', News::sole()->title.News::sole()->body));
        $this->assertSame(2, Wreck::count());

        // Nothing more until the time has come.
        $sectors = Sector::count();
        $this->artisan('discovery:run');
        $this->assertSame([$sectors, 1, 2], [Sector::count(), Wormhole::count(), Wreck::count()]);

        $this->travel(7)->hours();
        User::query()->update(['last_login' => now()]);
        $this->artisan('discovery:run');
        $this->assertSame([$sectors, 2, 2], [Sector::count(), Wormhole::count(), Wreck::count()]);

        $this->travel(49)->hours();
        config(['game.discovery.is_enabled' => false]);
        $this->artisan('discovery:run');
        $this->assertSame([0, 0], [Wormhole::count(), Wreck::count()]);
        $this->assertEmpty($this->features($this->player)->where('properties.type', 'discovery'));
    }

    public function testPlanetTypesAndSectorsChangeThePlanets()
    {
        $manager = app(DiscoveryManager::class);
        $planet = $this->player->capital;
        $values = ['mining_rate' => 100, 'production_rate' => 100, 'capacity' => 1000, 'supply' => 100, 'defense_bonus' => 0.5, 'construction_time_bonus' => 0.5];

        $this->assertSame(110, $manager->apply($planet, $values)['supply']);
        $this->assertSame(100, $manager->apply($planet, $values)['mining_rate']);

        $planet->resource_id = 6;
        $this->assertEqualsWithDelta(0.6, $manager->apply($planet, $values)['defense_bonus'], 0.0001);
        $planet->resource_id = 5;
        $this->assertEqualsWithDelta(0.55, $manager->apply($planet, $values)['construction_time_bonus'], 0.0001);
        $planet->resource_id = 4;
        $sector = Sector::create(['type' => Sector::ASTEROIDS, 'x' => 1100, 'y' => 1000, 'radius' => 500]);
        $manager->forget();
        $this->assertSame(135, $manager->apply($planet, $values)['mining_rate']);

        config(['game.discovery.is_enabled' => false]);
        $this->assertSame($values, $manager->apply($planet, $values));
        config(['game.discovery.is_enabled' => true]);

        // The cronjob updates the planets after a change.
        $this->artisan('discovery:run');
        $supply = Planet::find($planet->id)->supply;
        config(['game.discovery.world_bonus' => 0]);
        $this->artisan('discovery:run');
        $this->assertLessThan($supply, Planet::find($planet->id)->supply);

        // The shields are weaker in a nebula.
        $sector->update(['type' => Sector::NEBULA]);
        $manager->forget();
        $planet->defense_bonus = 0.2;
        $this->assertEqualsWithDelta(1.2 * 0.75 - 1, $manager->defenseBonus($planet), 0.0001);

        $this->by($this->player)->getJson("/api/planet/{$planet->id}")->assertOk()
            ->assertJsonPath('sector', 'nebula')->assertJsonPath('has_world', true)->assertJsonPath('has_passage', false);
        $this->getJson("/api/discovery/sector/{$sector->id}")->assertOk()->assertJsonPath('planets.0.id', $planet->id);
    }

    public function testNebulaHidesTheFleetsOfStrangers()
    {
        $stranger = $this->start(User::factory()->create(), 1400);
        $other = $this->start(User::factory()->create(), 1800);
        $make = function (User $end) use ($stranger) {
            $movement = Movement::create(['start_id' => $stranger->capital_id, 'end_id' => $end->capital_id, 'user_id' => $stranger->id, 'type' => Movement::TYPE_ATTACK, 'ended_at' => now()->addHour()]);
            $movement->units()->attach($this->fighter->id, ['quantity' => 1]);

            return $movement;
        };
        $passing = $make($other);
        $attack = $make($this->player);

        $fleets = fn (User $user) => $this->features($user)->where('properties.type', 'fleet')->pluck('properties.id');
        $this->assertEqualsCanonicalizing([$passing->id, $attack->id], $fleets($this->player)->all());

        Sector::create(['type' => Sector::NEBULA, 'x' => 1400, 'y' => 1400, 'radius' => 600]);
        app(DiscoveryManager::class)->forget();

        $this->assertSame([$attack->id], $fleets($this->player)->all());
        $this->getJson("/api/fleet/{$passing->id}")->assertNotFound();
        $this->getJson("/api/fleet/{$attack->id}")->assertOk();
        $this->assertCount(2, $fleets($stranger));
    }

    public function testFleetsUseTheWormhole()
    {
        $target = $this->start(User::factory()->create(), 50000);
        $before = $this->player->capital->travelTimeTo($target->capital);
        $wormhole = Wormhole::create(['x' => 49000, 'y' => 50000, 'end_x' => 1000, 'end_y' => 2000, 'ended_at' => now()->addDay()]);

        // 1000 pixels to the passage and 1000 pixels behind it.
        $time = $this->player->capital->travelTimeTo($target->capital);
        $this->assertEqualsWithDelta(2000 / 256 * 500, $time, 1);
        $this->assertGreaterThan($time, $before);

        $this->by($this->player)->getJson("/api/planet/{$target->capital_id}")
            ->assertJsonPath('has_passage', true)->assertJsonPath('travel_time', (int) $time);
        $this->postJson("/api/movement/attack/{$target->capital_id}", ['quantity' => [$this->fighter->id => 10]])->assertOk();

        $movement = Movement::sole();
        $this->assertSame([1000, 2000, 49000, 50000], $movement->passage());
        $seconds = $movement->remaining;
        [$x, $y] = $movement->position(now()->addSeconds((int) ($seconds / 4)));
        $this->assertSame(1000, $x);
        $this->assertEqualsWithDelta(1500, $y, 2);
        [$x, $y] = $movement->position(now()->addSeconds((int) ($seconds * 0.75)));
        $this->assertEqualsWithDelta(49500, $x, 2);
        $this->assertSame(50000, $y);

        // The defender can only meet it behind the passage, the attacked planet is there.
        $meet = app(FleetManager::class)->secondsToMeet($movement, 50000, 50000, 4);
        $this->assertNotNull($meet);
        $this->assertGreaterThanOrEqual($seconds / 2, $meet);
        [$x, $y] = $movement->position(now()->addSeconds($meet));
        $this->assertLessThanOrEqual($meet + 2, hypot(50000 - $x, 50000 - $y) * 500 / 256 / 4);
        $this->assertNotNull($near = app(FleetManager::class)->secondsToMeet($movement, 1000, 1900, 4));
        $this->assertLessThan($seconds / 2, $near);

        $fleet = $this->features($this->player)->where('properties.type', 'fleet')->first();
        $this->assertCount(2, $fleet['properties']['path']);
        $this->assertSame([1000, 2000], $fleet['properties']['end']);
        $this->getJson("/api/fleet/{$movement->id}")->assertJsonPath('has_passage', true);

        // The fleet finds the way back even if the wormhole is closed.
        $wormhole->delete();
        $this->arrive($movement);
        $return = Movement::sole();
        $this->assertSame([49000, 50000, 1000, 2000], $return->passage());
        $this->assertEqualsWithDelta($seconds, $return->remaining, 2);
        $this->arrive($return);
        $this->assertSame(0, Movement::count());
    }

    public function testSalvage()
    {
        $wreck = $this->wreck();
        $rival = $this->start(User::factory()->create(), 1500);
        $this->ships($rival, $this->transporter, 50);

        $this->by($this->player)->getJson('/api/discovery')->assertOk()->assertJsonPath('wrecks.0.id', $wreck->id);
        $this->getJson("/api/discovery/wreck/{$wreck->id}")->assertOk()
            ->assertJsonPath('total', 1500)
            ->assertJsonPath('hangars.0.id', $this->player->capital_id)
            ->assertJsonCount(2, 'hangars.0.units');

        $this->salvage($this->player, $wreck, [$this->transporter->id => 11])->assertStatus(422);
        $this->salvage($this->player, $wreck, [])->assertStatus(422);
        $this->salvage($this->player, $wreck, [$this->transporter->id => 10])->assertOk();
        $this->salvage($rival, $wreck, [$this->transporter->id => 50])->assertOk();
        $this->getJson("/api/discovery/wreck/{$wreck->id}")->assertJsonCount(2, 'fleets')->assertJsonPath('fleets.0.is_own', false);

        // Not an attack on the own planet.
        $this->by($this->player)->getJson('/api/monitor')->assertJsonPath('incoming', 0);
        $own = Movement::where('user_id', $this->player->id)->sole();
        $this->getJson("/api/fleet/{$own->id}")->assertJsonPath('is_salvage', true);

        $this->arrive($own);
        $this->assertSame([1 => 500], $wreck->fresh()->resources);
        $return = Movement::where('user_id', $this->player->id)->sole();
        $this->assertSame(1000, (int) $return->resources->sole()->pivot->quantity);
        $this->assertStringContainsString('1,000', Message::where('recipient_id', $this->player->id)->sole()->message);

        $this->arrive(Movement::where('user_id', $rival->id)->where('type', Movement::TYPE_SALVAGE)->sole());
        $this->assertNull($wreck->fresh());
        $this->assertSame(500, (int) Movement::where('user_id', $rival->id)->sole()->resources->sole()->pivot->quantity);

        // The next one finds nothing.
        $wreck = $this->wreck();
        $this->ships($this->player, $this->transporter, 5);
        $this->salvage($this->player, $wreck, [$this->transporter->id => 5])->assertOk();
        $wreck->delete();
        $this->arrive(Movement::where('type', Movement::TYPE_SALVAGE)->sole());
        $this->assertSame(0, Movement::where('type', Movement::TYPE_SALVAGE)->count());
        $this->by($this->player)->getJson("/api/discovery/wreck/{$wreck->id}")->assertNotFound();

        $late = $this->wreck(['ended_at' => now()->addSeconds(5)]);
        $this->ships($this->player, $this->transporter, 5);
        $this->salvage($this->player, $late, [$this->transporter->id => 1])->assertStatus(422)
            ->assertJsonPath('errors.discovery.0', trans('messages.discovery.too_late'));
    }

    public function testAsteroidsNeedMiningDrones()
    {
        $sector = Sector::create(['type' => Sector::ASTEROIDS, 'x' => 1200, 'y' => 1000, 'radius' => 500]);
        $asteroid = app(DiscoveryManager::class)->spawnAsteroid($sector, collect([$this->player->fresh()]));
        $this->assertTrue($asteroid->is_asteroid);
        $this->assertTrue($sector->contains($asteroid->x, $asteroid->y));
        app(DiscoveryManager::class)->spawnAsteroid($sector, collect([$this->player->fresh()]));
        $this->assertNull(app(DiscoveryManager::class)->spawnAsteroid($sector, collect([$this->player->fresh()])));

        $asteroid->update(['resources' => [1 => 100000]]);
        $id = $this->transporter->id;
        $this->salvage($this->player, $asteroid, [$id => 1])->assertStatus(422);
        $this->getJson("/api/discovery/wreck/{$asteroid->id}")->assertOk()->assertJsonPath('is_asteroid', true)->assertJsonCount(0, 'hangars');

        UnitDesign::create(['user_id' => $this->player->id, 'unit_id' => $id, 'slot_1' => 'drill']);
        $this->player->update(['experience' => 100000]);
        $this->by($this->player)->getJson("/api/discovery/wreck/{$asteroid->id}")->assertJsonCount(1, 'hangars')
            ->assertJsonPath('hangars.0.units.0.capacity', (int) round($this->transporter->fresh()->capacity * 1.25));
        $this->salvage($this->player, $asteroid, [$id => 1, $this->fighter->id => 5])->assertStatus(422);
        $this->salvage($this->player, $asteroid, [$id => 2])->assertOk();

        $movement = Movement::sole();
        $this->arrive($movement);
        $this->assertEqualsWithDelta(
            100000 - 2 * round($this->transporter->fresh()->capacity * 1.25), $asteroid->fresh()->resources[1], 2
        );
    }

    public function testStealthFleets()
    {
        config(['game.sensor.is_enabled' => false]);
        $enemy = $this->start(User::factory()->create(), 2000);
        $third = $this->start(User::factory()->create(), 3000);
        $this->by($this->player)->postJson("/api/movement/attack/{$enemy->capital_id}", ['quantity' => [$this->fighter->id => 10]])->assertOk();
        $movement = Movement::sole();
        $this->assertNotNull(app(FleetManager::class)->find($third->fresh(), $movement->id));

        UnitDesign::create(['user_id' => $this->player->id, 'unit_id' => $this->fighter->id, 'slot_1' => 'stealth']);
        $this->player->update(['experience' => 100000]);
        $movement = Movement::sole();
        $this->assertNull(app(FleetManager::class)->find($third->fresh(), $movement->id));
        $this->assertNotNull(app(FleetManager::class)->find($enemy->fresh(), $movement->id));
        $this->assertNotNull(app(FleetManager::class)->find($this->player->fresh(), $movement->id));
    }

    public function testBlackbox()
    {
        $found = [];

        for ($i = 0; $i < 60 && count($found) < 4; $i++) {
            Message::query()->delete();
            Movement::query()->delete();
            Wreck::query()->delete();
            $before = $this->player->fresh();
            $this->ships($this->player, $this->fighter, 1);
            $this->salvage($this->player, $this->wreck(['has_blackbox' => true, 'resources' => []]), [$this->fighter->id => 1])->assertOk();
            $this->arrive(Movement::sole());
            $after = $this->player->fresh();
            $this->assertSame(1, Message::count());

            if ($after->solarion > $before->solarion) {
                $found['solarion'] = true;
            } elseif ($after->experience > $before->experience) {
                $found['data'] = true;
            } elseif ($secret = Wreck::first()) {
                $found['map'] = true;
                $this->assertSame($this->player->id, (int) $secret->user_id);
                $this->by($this->player)->getJson("/api/discovery/wreck/{$secret->id}")->assertOk();
                $this->by($this->admin)->getJson("/api/discovery/wreck/{$secret->id}");
                $this->assertNull(Wreck::visibleTo($this->admin)->first());
            } else {
                $found['prototype'] = true;
                $this->assertGreaterThan(1, Movement::sole()->units->sum('pivot.quantity'));
            }
        }

        $this->assertCount(4, $found);
    }

    public function testBattlesLeaveWrecks()
    {
        $target = $this->start(User::factory()->create(), 1300);
        $this->ships($target, $this->fighter, 60);

        $this->by($this->player)->postJson("/api/movement/attack/{$target->capital_id}", ['quantity' => [$this->fighter->id => 200]])->assertOk();
        $this->arrive(Movement::sole());

        $wreck = Wreck::sole();
        $this->assertNull($wreck->user_id);
        $this->assertLessThan(250, hypot($wreck->x - 1300, $wreck->y - 1300));
        $this->assertGreaterThan(0, array_sum($wreck->resources));
        $this->assertSame(1, $this->features($this->player)->where('properties.kind', 'wreck')->count());
        $this->assertNull(app(DiscoveryManager::class)->debris(10, 1, 1));
    }

    public function testAdmin()
    {
        $this->actingAs($this->admin);
        $until = now()->addDays(2)->format('Y-m-d\TH:i:s');

        $this->post('/admin/sektoren', ['type' => 'pulsar', 'x' => 5000, 'y' => 5000, 'radius' => 700])->assertSessionHasNoErrors();
        $this->post('/admin/wurmloecher', ['x' => 1, 'y' => 2, 'end_x' => 3, 'end_y' => 4, 'ended_at' => $until])->assertSessionHasNoErrors();
        $this->post('/admin/truemmerfelder', [
            'x' => 1200, 'y' => 1000, 'resource_id' => 2, 'quantity' => 900, 'has_blackbox' => 1, 'user_id' => '', 'ended_at' => $until,
        ])->assertSessionHasNoErrors();

        $wreck = Wreck::sole();
        $this->assertSame([2 => 900], $wreck->resources);
        $this->assertTrue($wreck->has_blackbox);

        // The rest of the wreck stays as it is.
        $wreck->update(['resources' => [1 => 5, 3 => 7]]);
        $this->put("/admin/truemmerfelder/{$wreck->id}", ['x' => 1300, 'y' => 1000, 'has_blackbox' => 0, 'user_id' => $this->player->id, 'ended_at' => $until])
            ->assertSessionHasNoErrors();
        $this->assertSame([1 => 5, 3 => 7], $wreck->fresh()->resources);
        $this->assertSame(1300, (int) $wreck->fresh()->x);

        foreach (['sektoren' => Sector::sole()->id, 'wurmloecher' => Wormhole::sole()->id, 'truemmerfelder' => $wreck->id] as $section => $id) {
            $this->get("/admin/{$section}")->assertOk();
            $this->get("/admin/{$section}/{$id}")->assertOk();
            $this->actingAs($this->player)->get("/admin/{$section}")->assertNotFound();
            $this->actingAs($this->admin)->delete("/admin/{$section}/{$id}")->assertSessionHasNoErrors();
        }

        $this->assertSame([0, 0, 0], [Sector::count(), Wormhole::count(), Wreck::count()]);
    }
}
