<?php

namespace Tests\Feature\Api;

use App\Models\Building;
use App\Models\Construction;
use App\Models\Grid;
use App\Models\Planet;
use App\Models\User;
use App\Notifications\MessageSended;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Passport\Passport;
use Tests\TestCase;

class SyncTest extends TestCase
{
    use DatabaseMigrations;

    /**
     * @var User
     */
    protected $user;

    /**
     * @var Planet
     */
    protected $planet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->planet = Planet::factory()->create(['user_id' => $this->user->id]);

        $this->user->update([
            'capital_id' => $this->planet->id,
            'current_id' => $this->planet->id,
            'started_at' => Carbon::now(),
        ]);

        Passport::actingAs($this->user->fresh());
    }

    public function testVersionsAreStableWithoutChanges()
    {
        $versions = $this->sync();

        $this->assertSame($versions, $this->sync());
        $this->assertSame($this->user->id, $versions['user']['id']);
        $this->assertSame($this->planet->id, $versions['planet']['id']);
        $this->assertNull($versions['next']);
    }

    public function testVersionsMatchTheData()
    {
        $versions = $this->sync();

        $this->getJson('/api/user')->assertJson(['sync_version' => $versions['user']['version']]);
        $this->getJson('/api/planet')->assertJson(['sync_version' => $versions['planet']['version']]);
    }

    public function testVersionsAreChanged()
    {
        $before = $this->sync();

        $this->planet->fresh()->update(['custom_name' => 'Terra']);
        $after = $this->sync();
        $this->assertGreaterThan($before['planet']['version'], $after['planet']['version']);

        $this->user->notify(new MessageSended(1));
        $this->assertGreaterThan($after['user']['version'], $this->sync()['user']['version']);
    }

    public function testExpiredConstructionIsFinished()
    {
        // A slow computer must not change the result.
        Carbon::setTestNow(Carbon::now()->startOfSecond());

        $building = Building::factory()->create();
        $grid = Grid::factory()->create(['planet_id' => $this->planet->id, 'building_id' => null]);

        $construction = Construction::factory()->create([
            'building_id' => $building->id,
            'grid_id' => $grid->id,
            'level' => 1,
            'ended_at' => Carbon::now()->addSeconds(30),
        ]);

        $before = $this->sync();

        $this->assertEqualsWithDelta(30, $before['next'], 1);
        $this->assertTrue($construction->exists());

        Carbon::setTestNow(Carbon::now()->addSeconds(31));

        $after = $this->sync();

        $this->assertNull(Construction::find($construction->id));
        $this->assertSame($building->id, $grid->fresh()->building_id);
        $this->assertGreaterThan($before['planet']['version'], $after['planet']['version']);
        $this->assertNull($after['next']);

        Carbon::setTestNow();
    }

    protected function sync()
    {
        return $this->getJson('/api/sync')->assertStatus(200)->json();
    }
}
