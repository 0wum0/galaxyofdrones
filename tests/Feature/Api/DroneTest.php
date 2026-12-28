<?php

namespace Tests\Feature\Api;

use App\Game\DesignManager;
use App\Game\FleetManager;
use App\Game\RepairManager;
use App\Game\SensorManager;
use App\Game\VoiceManager;
use App\Models\Building;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use App\Models\Wreck;
use App\Support\Drones;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class DroneTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();
    }

    protected function drone($name)
    {
        return Unit::where('name->en', $name)->sole();
    }

    protected function by(User $user)
    {
        app()->forgetInstance(SensorManager::class);
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function ships(User $user, $name, $quantity)
    {
        Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $this->drone($name)->id], ['quantity' => $quantity]);
    }

    protected function sees(User $user, Movement $movement)
    {
        app()->forgetInstance(SensorManager::class);

        return app(FleetManager::class)->find($user->fresh(), $movement->id) !== null;
    }

    public function testEveryDroneIsComplete()
    {
        $this->assertSame(array_keys(Drones::ALL), array_keys(Drones::TEXTS));
        $this->assertCount(19, Unit::all());

        foreach (Unit::all() as $unit) {
            $image = $unit->sprite_id ?: $unit->id;
            $this->assertFileExists(resource_path("images/drone-{$image}.webp"));

            if ($image > 8) {
                $this->assertFileExists(resource_path("images/unit-{$image}.webp"));
                $this->assertFileExists(resource_path("images/unit-{$image}-sm.webp"));
            }

            if ($unit->ability) {
                $this->assertNotSame("messages.abilities.{$unit->ability}", trans("messages.abilities.{$unit->ability}"));
            }
        }

        // The originals stay the default.
        $this->assertSame('Goliath', Unit::findByType(Unit::TYPE_TRANSPORTER)->name['en']);
        $this->assertSame('Icarus', Unit::findByType(Unit::TYPE_SCOUT)->name['en']);
    }

    public function testMigrationCompletesOldGames()
    {
        Unit::where('sprite_id', '>', 8)->orWhereIn('name->en', array_keys(Drones::ALL))->delete();
        $this->assertSame(8, Unit::count());
        $migration = require database_path('migrations/2026_12_28_000066_add_drones.php');

        foreach ([1, 2] as $ignored) {
            $migration->up();
            $this->assertSame(19, Unit::count());
            $this->assertSame(1, DB::table('unit_user')->where('user_id', $this->player->id)
                ->where('unit_id', $this->drone('Vulcan')->id)->where('is_researched', true)->count());
        }

        $this->assertSame('mining', $this->drone('Vulcan')->ability);
    }

    public function testVulcanMinesAsteroids()
    {
        $asteroid = Wreck::create(['x' => 1200, 'y' => 1000, 'resources' => [1 => 100000], 'has_blackbox' => false, 'is_asteroid' => true, 'ended_at' => now()->addDay()]);
        $url = "/api/discovery/wreck/{$asteroid->id}";
        $this->ships($this->player, 'Hermes', 5);
        $this->by($this->player)->getJson($url)->assertOk()->assertJsonCount(0, 'hangars');

        $this->ships($this->player, 'Vulcan', 5);
        $this->by($this->player)->getJson($url)->assertJsonCount(1, 'hangars')->assertJsonCount(1, 'hangars.0.units');
        $this->postJson($url, ['planet_id' => $this->player->capital_id, 'quantity' => [$this->drone('Vulcan')->id => 2]])->assertOk();
        $this->assertSame(Movement::TYPE_SALVAGE, (int) Movement::sole()->type);
    }

    public function testSensorsFindTheFleetsOfOthers()
    {
        $first = $this->start(User::factory()->create(), 9000);
        $second = $this->start(User::factory()->create(), 9500);
        $movement = Movement::create(['start_id' => $first->capital_id, 'end_id' => $second->capital_id, 'user_id' => $first->id, 'type' => Movement::TYPE_ATTACK, 'ended_at' => now()->addHour()]);
        $movement->units()->attach($this->drone('Falcon')->id, ['quantity' => 1]);
        $url = '/api/starmap/geo-json/9/0,0,16384,16384';
        $features = fn ($type) => collect($this->by($this->player)->getJson($url)->assertOk()->json('features'))->where('properties.type', $type);

        // The players of the fleet always know it, everyone else needs the sensors.
        $this->assertTrue($this->sees($first, $movement));
        $this->assertTrue($this->sees($second, $movement));
        $this->assertFalse($this->sees($this->player, $movement));
        $this->assertCount(0, $features('fleet'));
        $this->assertSame(1000, $features('sensor')->sole()['properties']['radius']);
        $this->getJson("/api/fleet/{$movement->id}")->assertNotFound();

        // Each level sees further.
        $tower = Building::where('type', Building::TYPE_SCOUT)->sole();
        $grid = $this->grid($this->player, 0);
        $grid->update(['building_id' => $tower->id, 'level' => 10]);
        $this->assertSame(6000, $features('sensor')->sole()['properties']['radius']);
        $this->assertFalse($this->sees($this->player, $movement));

        $grid->update(['level' => 21]);
        $this->assertTrue($this->sees($this->player, $movement));
        $this->assertCount(1, $features('fleet'));
        $this->getJson("/api/scout/{$grid->id}")->assertOk()->assertJsonPath('sensor.range', 11500);

        // Heimdall helps a smaller tower.
        $grid->update(['level' => 18]);
        $this->assertFalse($this->sees($this->player, $movement));
        $this->ships($this->player, 'Heimdall', 100);
        $this->assertSame(12000, $features('sensor')->sole()['properties']['radius']);
        $this->assertTrue($this->sees($this->player, $movement));

        // Nyx is invisible even for the best sensors.
        $movement->units()->sync([$this->drone('Nyx')->id => ['quantity' => 1]]);
        $this->assertFalse($this->sees($this->player, $movement->fresh()));
        $this->assertTrue($this->sees($second, $movement->fresh()));

        config(['game.sensor.is_enabled' => false]);
        $this->assertCount(0, $features('sensor'));
    }

    public function testRepairSavesDrones()
    {
        $repair = $this->drone('Asklepios');
        $falcon = $this->drone('Falcon');
        $manager = app(RepairManager::class);

        $this->assertSame(0.5, $manager->rate(0.5, [[$falcon, 100]]));
        $this->assertEqualsWithDelta(0.35, $manager->rate(0.5, [[$falcon, 100], [$repair, 10]]), 0.0001);
        $this->assertEqualsWithDelta(0.35, $manager->rate(0.5, [[$falcon, 100], [$repair, 500]]), 0.0001);
        $this->assertSame(1, $manager->rate(1, [[$falcon, 100], [$repair, 10]]));
    }

    public function testChosenFreighterAndScout()
    {
        $target = $this->start(User::factory()->create(), 1500);
        $own = $this->planet(1300);
        $own->update(['user_id' => $this->player->id]);
        $this->ships($this->player, 'Hermes', 5);
        $this->ships($this->player, 'Argus', 5);
        DB::table('stocks')->updateOrInsert(['planet_id' => $this->player->capital_id, 'resource_id' => 1], ['quantity' => 1000, 'last_quantity_changed' => now()]);
        $this->player->resources()->updateExistingPivot(1, ['quantity' => 1000]);

        $url = "/api/movement/scout/{$target->capital_id}";
        $this->by($this->player)->postJson($url, ['quantity' => 2])->assertStatus(400);
        $this->postJson($url, ['quantity' => 2, 'unit_id' => $this->drone('Hermes')->id])->assertNotFound();
        $this->postJson($url, ['quantity' => 2, 'unit_id' => $this->drone('Argus')->id])->assertOk();
        $this->assertSame($this->drone('Argus')->id, Movement::where('type', Movement::TYPE_SCOUT)->sole()->units->sole()->id);

        $this->postJson("/api/movement/transport/{$own->id}", ['quantity' => [1 => 100], 'unit_id' => $this->drone('Hermes')->id])->assertOk();
        $this->assertSame($this->drone('Hermes')->id, Movement::where('type', Movement::TYPE_TRANSPORT)->sole()->units->sole()->id);
    }

    public function testVoice()
    {
        $manager = app(VoiceManager::class);
        $this->by($this->player)->getJson('/api/sync')->assertOk()->assertJsonPath('voice', []);

        Message::create(['sender_id' => $this->admin->id, 'recipient_id' => $this->player->id, 'message' => 'Hallo']);
        $enemy = $this->start(User::factory()->create(), 1500);
        $this->ships($enemy, 'Falcon', 5);
        $this->by($enemy)->postJson("/api/movement/attack/{$this->player->capital_id}", ['quantity' => [$this->drone('Falcon')->id => 5]])->assertOk();

        $voice = $this->by($this->player)->getJson('/api/sync')->json('voice');
        $this->assertSame(['message', 'attack'], array_column($voice, 'type'));
        $this->assertStringContainsString('chef', $voice[0]['text']);
        $this->assertGreaterThan($voice[0]['id'], $voice[1]['id']);

        foreach (range(1, 20) as $ignored) {
            $manager->say($this->player, VoiceManager::DRONES, 'message');
        }

        $this->assertCount(VoiceManager::MAX_COUNT, $manager->get($this->player));
        $this->assertSame([], $manager->get($enemy));
    }

    public function testInnateAbilities()
    {
        $this->assertTrue(Unit::ABILITIES[Unit::ABILITY_BREAKER] !== []);
        $this->assertGreaterThan(0, app(DesignManager::class)->special($this->player, $this->drone('Thor')->id, 'breaker'));
    }
}
