<?php

namespace Tests\Unit\Game;

use App\Game\MissionManager;
use App\Models\Planet;
use App\Models\Resource;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class MissionManagerTest extends TestCase
{
    use DatabaseMigrations;

    public function testCreateRand()
    {
        $user = User::factory()->create();

        Planet::factory()->create([
            'user_id' => $user->id,
            'resource_id' => Resource::factory()->create(['frequency' => 1, 'efficiency' => 1.05])->id,
            'capacity' => 1000,
        ]);

        $mission = $this->app->make(MissionManager::class)->createRand($user);

        $this->assertFalse($mission->fresh()->isExpired());
        $this->assertGreaterThan(0, $mission->fresh()->energy);
        $this->assertSame(1, $mission->resources()->count());
    }
}
