<?php

namespace Tests\Unit\Game;

use App\Game\MovementManager;
use App\Models\Grid;
use App\Models\Movement;
use App\Models\Planet;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\BuildingsTableSeeder;
use Database\Seeders\ResourcesTableSeeder;
use Database\Seeders\UnitsTableSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class OccupyTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([BuildingsTableSeeder::class, ResourcesTableSeeder::class, UnitsTableSeeder::class]);
    }

    /**
     * The player got the energy of the state before.
     */
    public function testEnergyOfThePlayerIsTheSumOfThePlanets()
    {
        $user = User::factory()->create();
        $planet = Planet::factory()->create(['user_id' => null, 'resource_id' => 1]);
        $grid = Grid::factory()->create([
            'planet_id' => $planet->id, 'type' => Grid::TYPE_CENTRAL, 'building_id' => null, 'level' => null,
        ]);

        $user->occupy($planet);

        $this->assertGreaterThan(0, $planet->fresh()->production_rate);
        $this->assertSame($planet->fresh()->production_rate, $user->fresh()->production_rate);

        $grid->fresh()->update(['level' => 10]);
        $this->assertSame($planet->fresh()->production_rate, $user->fresh()->production_rate);

        $planet->fresh()->update(['user_id' => null]);
        $this->assertSame(0, (int) $user->fresh()->production_rate);
    }
}
