<?php

namespace Tests\Feature\Api;

use App\Game\MovementManager;
use App\Models\Expedition;
use App\Models\Mission;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Resource;
use App\Models\Star;
use App\Models\Stock;
use App\Models\Unit;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class MothershipTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Passport::actingAs($this->player->fresh());
    }

    public function testMissionWithTheCapital()
    {
        $capital = $this->player->capital;
        $resource = Resource::where('id', '!=', $capital->resource_id)->first();
        $mission = Mission::factory()->create(['user_id' => $this->player->id, 'ended_at' => now()->addHour()]);
        $mission->resources()->attach($resource->id, ['quantity' => 100]);
        Stock::where('planet_id', $capital->id)->delete();
        $stock = Stock::create(['planet_id' => $capital->id, 'resource_id' => $resource->id, 'quantity' => 70]);
        $this->player->resources()->detach($resource->id);

        $this->post("/api/mission/{$mission->id}")->assertStatus(400);

        $this->player->resources()->attach($resource->id, ['is_researched' => true, 'quantity' => 40]);

        $item = collect($this->getJson('/api/mission')->assertOk()->json('resources'))->firstWhere('id', $resource->id);
        $this->assertSame([40, 70], [$item['quantity'], $item['planet_quantity']]);

        $this->post("/api/mission/{$mission->id}")->assertOk();

        // First the mothership, then the capital.
        $this->assertSame(0, $this->player->resources()->find($resource->id)->pivot->quantity);
        $this->assertEquals(10, $stock->fresh()->quantity);
        $this->post("/api/mission/{$mission->id}")->assertNotFound();
    }

    public function testExpeditionWithTheCapital()
    {
        $unit = Unit::where('type', Unit::TYPE_SCOUT)->first();
        $expedition = Expedition::factory()->create([
            'user_id' => $this->player->id, 'star_id' => Star::factory()->create(['x' => 9000, 'y' => 9000])->id, 'ended_at' => now()->addHour(),
        ]);
        $expedition->units()->attach($unit->id, ['quantity' => 6]);
        $this->player->units()->detach($unit->id);

        $this->post("/api/expedition/{$expedition->id}")->assertStatus(400);

        $population = Population::create(['planet_id' => $this->player->capital_id, 'unit_id' => $unit->id, 'quantity' => 8]);

        $item = collect($this->getJson('/api/expedition')->assertOk()->json('units'))->firstWhere('id', $unit->id);
        $this->assertSame([0, 8], [$item['quantity'], $item['planet_quantity']]);

        $this->post("/api/expedition/{$expedition->id}")->assertOk();
        $this->assertSame(2, (int) $population->fresh()->quantity);
    }

    public function testFleets()
    {
        $unit = Unit::where('type', Unit::TYPE_FIGHTER)->first();
        Population::create(['planet_id' => $this->player->capital_id, 'unit_id' => $unit->id, 'quantity' => 8]);

        $this->assertSame([], $this->getJson('/api/monitor/show')->assertOk()->json('fleets'));

        app(MovementManager::class)->createAttack(
            $this->planet(4000), $unit->newCollection([$unit]), collect([$unit->id => 5])
        );

        $fleets = $this->getJson('/api/monitor/show')->assertOk()->json('fleets');
        $this->assertCount(1, $fleets);
        $this->assertSame(Movement::TYPE_ATTACK, $fleets[0]['type']);
        $this->assertSame($this->player->capital_id, $fleets[0]['start']['id']);
        $this->assertSame([5], array_column($fleets[0]['units'], 'quantity'));
        $this->assertSame([], $this->getJson('/api/monitor/show')->json('incoming_movements'));
    }
}
