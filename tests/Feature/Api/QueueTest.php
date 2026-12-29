<?php

namespace Tests\Feature\Api;

use App\Game\QueueManager;
use App\Game\TrainingManager;
use App\Game\UpgradeManager;
use App\Models\Building;
use App\Models\Grid;
use App\Models\QueueItem;
use App\Models\Training;
use App\Models\Unit;
use App\Models\Upgrade;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class QueueTest extends AdminTestCase
{
    protected $grid;

    protected $unit;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();

        $this->player->update(['energy' => 1000000, 'last_energy_changed' => now()]);
        $this->unit = Unit::findByType(Unit::TYPE_SCOUT);
        $this->grid = Grid::where('planet_id', $this->player->capital_id)->whereNull('building_id')
            ->where('type', Grid::TYPE_PLAIN)->first();
        $this->grid->update(['building_id' => Building::where('type', Building::TYPE_TRAINER)->value('id'), 'level' => 1]);

        Passport::actingAs($this->player->fresh());
    }

    protected function setEnergy($energy)
    {
        $this->player->fresh()->update(['energy' => $energy, 'last_energy_changed' => now()]);
        Passport::actingAs($this->player->fresh());
    }

    public function testUpgrades()
    {
        $url = "/api/queue/{$this->grid->id}";

        // The first one starts directly, the others wait.
        $this->postJson($url)->assertOk();
        $this->assertSame([2, 0], [Upgrade::sole()->level, QueueItem::count()]);

        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertOk();
        $energy = $this->player->fresh()->energy;

        $state = $this->getJson("/api/upgrade/{$this->grid->id}")->assertOk()->json();
        $this->assertSame([3, 4], array_column($state['queue'], 'level'));
        $this->assertSame([5, null], [$state['queue_next']['level'], $state['queue_waits_for']]);

        // The next level starts by itself and is paid now.
        app(UpgradeManager::class)->finish(Upgrade::sole());
        $this->assertSame([2, 3, 1], [$this->grid->fresh()->level, Upgrade::sole()->level, QueueItem::count()]);
        $this->assertEquals($energy - $state['queue'][0]['cost'], $this->player->fresh()->energy);

        // Without energy it waits.
        $this->setEnergy(0);
        app(UpgradeManager::class)->finish(Upgrade::sole());
        $this->assertSame([0, 1], [Upgrade::count(), QueueItem::count()]);
        $this->getJson("/api/upgrade/{$this->grid->id}")->assertJsonPath('queue_waits_for', 'energy');
        app(QueueManager::class)->run();
        $this->assertSame(0, Upgrade::count());

        $this->setEnergy(1000000);
        $this->artisan('game:tick')->assertSuccessful();
        $this->assertSame([4, 0], [Upgrade::sole()->level, QueueItem::count()]);

        // The planned levels need the canceled one.
        $this->postJson($url)->assertOk();
        $this->deleteJson("/api/upgrade/{$this->grid->id}")->assertOk();
        $this->assertSame([0, 0], [Upgrade::count(), QueueItem::count()]);
    }

    public function testUpgradeLimits()
    {
        $url = "/api/queue/{$this->grid->id}";

        for ($i = 0; $i <= QueueManager::LIMIT; ++$i) {
            $this->postJson($url)->assertOk();
        }

        $this->postJson($url)->assertStatus(422)->assertJsonValidationErrors('queue');
        $this->getJson("/api/upgrade/{$this->grid->id}")->assertJsonPath('queue_next', null);

        QueueItem::query()->delete();
        Upgrade::query()->delete();
        $this->grid->update(['level' => $this->grid->building->end_level]);
        $this->postJson($url)->assertStatus(422);

        $empty = Grid::where('planet_id', $this->player->capital_id)->whereNull('building_id')->first();
        $this->postJson("/api/queue/{$empty->id}")->assertStatus(400);
    }

    public function testTrainings()
    {
        $url = "/api/queue/{$this->grid->id}/{$this->unit->id}";

        $this->postJson($url, ['quantity' => 2])->assertOk();
        $this->postJson($url, ['quantity' => 3])->assertOk();
        $this->assertSame([2, 1], [Training::sole()->quantity, QueueItem::count()]);

        $this->getJson("/api/trainer/{$this->grid->id}")->assertOk()
            ->assertJsonPath('unit_id', $this->unit->id)
            ->assertJsonPath('queue.0.quantity', 3)
            ->assertJsonPath('is_queue_full', false);

        app(TrainingManager::class)->finish(Training::sole());
        $this->assertSame([3, 0], [Training::sole()->quantity, QueueItem::count()]);

        // The next one also starts after a cancel.
        $this->postJson($url, ['quantity' => 1])->assertOk();
        $this->deleteJson("/api/trainer/{$this->grid->id}")->assertOk();
        $this->assertSame([1, 0], [Training::sole()->quantity, QueueItem::count()]);

        // Without space it waits.
        $free = $this->grid->planet->fresh()->free_supply;
        $this->postJson($url, ['quantity' => intdiv($free, $this->unit->supply) + 1])->assertOk();
        app(TrainingManager::class)->finish(Training::sole());
        $this->assertSame([0, 1], [Training::count(), QueueItem::count()]);
        $this->getJson("/api/trainer/{$this->grid->id}")->assertJsonPath('queue_waits_for', 'supply');

        $this->postJson($url, ['quantity' => 100000])->assertStatus(422);
        $this->postJson($url, ['quantity' => 0])->assertStatus(400);

        // An upgrade and the units have their own queues.
        $this->postJson("/api/queue/{$this->grid->id}")->assertOk();
        $this->assertSame([1, 1], [Upgrade::count(), QueueItem::count()]);
    }

    public function testRemove()
    {
        $url = "/api/queue/{$this->grid->id}";
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertOk();
        $this->postJson("{$url}/{$this->unit->id}", ['quantity' => 1])->assertOk();
        $this->postJson("{$url}/{$this->unit->id}", ['quantity' => 1])->assertOk();
        $items = QueueItem::orderBy('id')->get();
        $this->assertCount(2, $items);

        // Only the owner may change it.
        $other = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        Passport::actingAs($other->fresh());
        $this->deleteJson("/api/queue/{$items[0]->id}")->assertStatus(403);
        $this->postJson($url)->assertStatus(403);
        $this->postJson("{$url}/{$this->unit->id}", ['quantity' => 1])->assertStatus(403);

        Passport::actingAs($this->player->fresh());
        $this->deleteJson("/api/queue/{$items[1]->id}")->assertOk();
        $this->assertSame([$items[0]->id], QueueItem::pluck('id')->all());

        // Nothing starts during the vacation, and nothing is left on a lost planet.
        Upgrade::query()->delete();
        $this->player->fresh()->update(['vacation_until' => now()->addDays(3)]);
        app(QueueManager::class)->run();
        $this->assertSame([0, 1], [Upgrade::count(), QueueItem::count()]);

        $this->grid->planet->fresh()->update(['user_id' => $other->id]);
        $this->assertSame(0, QueueItem::count());
    }

    public function testDemolish()
    {
        $this->postJson("/api/queue/{$this->grid->id}")->assertOk();
        $this->postJson("/api/queue/{$this->grid->id}")->assertOk();
        $this->grid->fresh()->demolishBuilding();
        $this->assertSame([0, 0], [Upgrade::count(), QueueItem::count()]);
    }
}
