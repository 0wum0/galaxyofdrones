<?php

namespace Tests\Unit\Game;

use App\Game\CompletionManager;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Stock;
use App\Models\Training;
use App\Models\Unit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProductionTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-28 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function testEnergyIsProduced()
    {
        $user = User::factory()->create([
            'energy' => 100,
            'production_rate' => 3600,
            'last_energy_changed' => Carbon::now(),
        ])->fresh();

        $this->assertEquals(100, $user->energy);

        Carbon::setTestNow(Carbon::now()->addSeconds(50));

        $this->assertEquals(150, $user->energy);
    }

    public function testResourceIsMined()
    {
        $planet = Planet::factory()->create([
            'capacity' => 1000,
            'mining_rate' => 3600,
        ]);

        $stock = Stock::factory()->create([
            'planet_id' => $planet->id,
            'resource_id' => $planet->resource_id,
            'quantity' => 100,
            'last_quantity_changed' => Carbon::now(),
        ])->fresh();

        Carbon::setTestNow(Carbon::now()->addSeconds(50));

        $this->assertEquals(150, $stock->quantity);
    }

    public function testRemainingIsWholeAndNeverNegative()
    {
        $training = Training::factory()->create([
            'ended_at' => Carbon::now()->addSeconds(30),
        ])->fresh();

        $this->assertSame(30, $training->remaining);

        Carbon::setTestNow(Carbon::now()->addMilliseconds(10500));
        $this->assertSame(19, $training->remaining);

        Carbon::setTestNow(Carbon::now()->addSeconds(60));
        $this->assertSame(0, $training->remaining);
        $this->assertTrue($training->isExpired());
    }

    public function testReturnTakesTheSameTime()
    {
        // The sync queue would finish the return immediately.
        Queue::fake();

        $user = User::factory()->create(['started_at' => Carbon::now()]);
        $start = Planet::factory()->create(['user_id' => $user->id, 'x' => 1, 'y' => 1]);
        $end = Planet::factory()->create(['user_id' => $user->id, 'x' => 9, 'y' => 9]);

        $movement = Movement::factory()->create([
            'start_id' => $start->id,
            'end_id' => $end->id,
            'user_id' => $user->id,
            'type' => Movement::TYPE_TRANSPORT,
            'ended_at' => Carbon::now()->addSeconds(120),
        ]);

        $movement->units()->attach(Unit::factory()->create()->id, ['quantity' => 5]);

        Carbon::setTestNow(Carbon::now()->addSeconds(121));

        $this->app->make(CompletionManager::class)->finish(Movement::class, $movement->id);

        $return = Movement::first();

        $this->assertSame($start->id, $return->end_id);
        $this->assertSame(120, $return->remaining);
    }
}
