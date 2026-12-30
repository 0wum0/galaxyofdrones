<?php

namespace Tests\Feature\Api;

use App\Game\ConstructionManager;
use App\Game\EventManager;
use App\Models\Building;
use App\Models\GalaxyEvent;
use App\Models\Grid;
use App\Models\Message;
use App\Models\Mission;
use App\Models\Planet;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class EventTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-12-28 12:00:00'));
        config(['game.event.is_enabled' => false, 'game.event.eclipse_days' => 0]);
        User::whereKey($this->player->id)->toBase()->update(['last_login' => Carbon::now()]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    protected function event($type, $start = 0, $hours = 24, $bonus = 100)
    {
        return GalaxyEvent::create([
            'type' => $type, 'bonus' => $bonus,
            'starts_at' => Carbon::now()->addHours($start), 'ended_at' => Carbon::now()->addHours($start + $hours),
        ]);
    }

    public function testProductionCountsOnlyDuringTheEvent()
    {
        $planet = $this->player->capital;
        Planet::whereKey($planet->id)->toBase()->update(['mining_rate' => 100, 'capacity' => 100000]);
        User::whereKey($this->player->id)->toBase()->update(['energy' => 0, 'production_rate' => 100, 'last_energy_changed' => Carbon::now()]);
        Stock::where('planet_id', $planet->id)->delete();
        Stock::create(['planet_id' => $planet->id, 'resource_id' => $planet->resource_id, 'quantity' => 0, 'last_quantity_changed' => Carbon::now()]);

        $this->event('mining', 2, 3);
        $this->event('energy', 1, 1, 50);

        $quantities = fn () => [(int) $planet->fresh()->stocks()->first()->quantity, (int) $this->player->fresh()->energy];

        foreach ([1 => [100, 100], 2 => [200, 250], 4 => [600, 450], 5 => [800, 550], 10 => [1300, 1050]] as $hour => $expected) {
            Carbon::setTestNow(Carbon::parse('2026-12-28 12:00:00')->addHours($hour));
            $this->assertSame($expected, $quantities(), "Hour {$hour}");
        }

        // It is the same if the stock was saved in the middle of the event.
        Carbon::setTestNow(Carbon::parse('2026-12-28 16:00:00'));
        $planet->fresh()->stocks()->first()->decrementQuantity(100);
        Carbon::setTestNow(Carbon::parse('2026-12-28 22:00:00'));
        $this->assertSame(1200, $quantities()[0]);
    }

    public function testRatesTimesAndRewards()
    {
        $building = Building::where('type', Building::TYPE_MINER)->first()->applyModifiers(['level' => 1]);
        $unit = Unit::find(1);
        $before = [$building->construction_time, $unit->train_time, $unit->speed];
        Planet::whereKey($this->player->capital_id)->toBase()->update(['mining_rate' => 100, 'production_rate' => 40]);

        foreach (['build', 'fleet', 'mining', 'energy', 'mission'] as $type) {
            $this->event($type);
        }

        $this->assertEquals([round($before[0] / 2), round($before[1] / 2), $before[2] * 2], [$building->construction_time, $unit->train_time, $unit->speed]);

        Passport::actingAs($this->player->fresh());
        $this->getJson('/api/planet')->assertOk()->assertJsonPath('mining_rate', 200)->assertJsonPath('production_rate', 80);

        $mission = Mission::create(['user_id' => $this->player->id, 'energy' => 10, 'experience' => 20, 'ended_at' => Carbon::now()->addHour()]);
        $this->getJson('/api/mission')->assertJsonPath('missions.0.energy', 20)->assertJsonPath('missions.0.experience', 40);
        User::whereKey($this->player->id)->toBase()->update(['energy' => 0, 'production_rate' => 0, 'experience' => 0]);
        $this->postJson("/api/mission/{$mission->id}")->assertOk();
        $this->assertSame([20, 40], [(int) $this->player->fresh()->energy, (int) $this->player->fresh()->experience]);
        $this->assertSame(40, $this->player->missionLogs()->first()->experience);
    }

    public function testBuildingIsNotRefundedTwice()
    {
        Queue::fake();

        $grid = $this->grid($this->player, Grid::TYPE_PLAIN);
        $building = Building::find(3)->applyModifiers(['level' => 1]);
        User::whereKey($this->player->id)->toBase()->update(['energy' => 100000, 'production_rate' => 0]);

        $manager = app(ConstructionManager::class);
        $construction = $manager->create($grid->fresh(), $building);
        $this->event('build', 0, 24, 300);
        $manager->cancel($construction->fresh());

        $this->assertSame(100000, (int) $this->player->fresh()->energy);
    }

    public function testRun()
    {
        $manager = app(EventManager::class);
        $version = fn () => [(int) $this->player->fresh()->sync_version, (int) $this->player->capital->fresh()->sync_version];

        $manager->run();
        $this->assertSame(0, GalaxyEvent::count());

        config(['game.event.is_enabled' => true]);
        $before = $version();
        $manager->run();
        $manager->run();

        $event = GalaxyEvent::sole();
        $this->assertSame([GalaxyEvent::STATE_RUNNING, 50], [$event->state, $event->bonus]);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());
        $this->assertStringNotContainsString('messages.', Message::first()->message);
        $this->assertNotEquals($before, $version());

        Passport::actingAs($this->player->fresh());
        $this->getJson('/api/task')->assertJsonCount(1, 'events')->assertJsonPath('events.0.is_running', true);

        Carbon::setTestNow(Carbon::now()->addDay());
        $before = $version();
        $manager->run();
        $this->assertSame(GalaxyEvent::STATE_FINISHED, $event->fresh()->state);
        $this->assertNotEquals($before, $version());
        $this->getJson('/api/task')->assertJsonPath('events', []);

        // After the break there is a different one.
        Carbon::setTestNow(Carbon::now()->addDays(2)->addMinute());
        $manager->run();
        $this->assertSame(2, GalaxyEvent::count());
        $this->assertNotSame($event->type, GalaxyEvent::orderByDesc('id')->first()->type);
    }

    public function testAdmin()
    {
        $time = fn ($hours) => Carbon::now('Europe/Berlin')->addHours($hours)->format('Y-m-d\TH:i:s');
        $values = ['type' => 'hunt', 'bonus' => 100, 'starts_at' => $time(-5), 'ended_at' => $time(5)];

        $this->post('/admin/ereignisse', ['ended_at' => $time(-1)] + $values)->assertSessionHasErrors('ended_at');
        $this->post('/admin/ereignisse', ['type' => 'nichts'] + $values)->assertSessionHasErrors('type');
        $this->post('/admin/ereignisse', $values)->assertSessionHasNoErrors();

        // It never starts in the past.
        $event = GalaxyEvent::sole();
        $this->assertTrue($event->starts_at->equalTo(Carbon::now()));
        $this->assertSame(GalaxyEvent::STATE_RUNNING, $event->state);
        $this->assertSame(2.0, (float) app(EventManager::class)->factor('hunt'));

        $this->delete("/admin/ereignisse/{$event->id}")->assertSessionHas('admin_error');
        $this->assertNotNull($event->fresh());

        Carbon::setTestNow(Carbon::now()->addHour());
        $this->submit('ereignisse', $event->id, ['ended_at' => $time(-1)])->assertSessionHasNoErrors();
        $this->assertTrue($event->fresh()->ended_at->equalTo(Carbon::now()));
        $this->assertSame(GalaxyEvent::STATE_FINISHED, $event->fresh()->state);

        Carbon::setTestNow(Carbon::now()->addHour());
        $this->submit('ereignisse', $event->id, ['ended_at' => $time(9)])->assertSessionHasErrors('ended_at');

        $this->post('/admin/ereignisse', ['starts_at' => $time(3)] + ['ended_at' => $time(9)] + $values)->assertSessionHasNoErrors();
        $planned = GalaxyEvent::orderByDesc('id')->first();
        $this->assertSame(GalaxyEvent::STATE_PLANNED, $planned->state);
        $this->delete("/admin/ereignisse/{$planned->id}")->assertSessionHas('admin_success');
    }
}
