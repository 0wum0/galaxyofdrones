<?php

namespace Tests\Unit\Game;

use App\Models\Planet;
use App\Models\Resource;
use App\Models\User;
use App\Starmap\Generator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StartPlanetTest extends TestCase
{
    use RefreshDatabase;

    protected $resource;

    protected $center = Generator::SIZE / 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->resource = Resource::factory()->create(['is_unlocked' => true, 'sort_order' => 1]);
    }

    protected function planet($x, $y, $attributes = [])
    {
        return Planet::factory()->create($attributes + [
            'user_id' => null, 'resource_id' => $this->resource->id, 'size' => Planet::SIZE_SMALL,
            'x' => $this->center + $x, 'y' => $this->center + $y,
        ]);
    }

    protected function home($x, $y)
    {
        $user = User::factory()->create(['started_at' => Carbon::now()]);
        $home = $this->planet($x, $y, ['user_id' => $user->id]);
        $user->update(['capital_id' => $home->id]);

        return $home;
    }

    protected function found()
    {
        return collect(range(1, 40))->map(fn () => Planet::findFreeCapital()->id)->unique()->sort()->values()->all();
    }

    public function testSpread()
    {
        config(['game.start.neighbor_chance' => 0]);

        $this->home(0, 0);
        $this->planet(500, 0);
        $near = $this->planet(3000, 0);
        $far = $this->planet(-40000, 9000);
        $this->planet(64000, 0);

        $this->assertEquals([$near->id, $far->id], $this->found());
    }

    public function testNeighbor()
    {
        config(['game.start.neighbor_chance' => 100]);

        $this->home(20000, 0);
        $this->planet(20500, 0);
        $near = $this->planet(23000, 0);
        $far = $this->planet(-20000, 0);

        $this->assertEquals([$near->id], $this->found());

        // Without a free neighbor the player starts somewhere else.
        $near->delete();
        $this->assertEquals([$far->id], $this->found());
    }

    public function testFriend()
    {
        config(['game.start.neighbor_chance' => 0]);

        $inviter = $this->home(20000, 0)->user_id;
        $this->planet(20500, 0);
        $near = $this->planet(23000, 0);
        $next = $this->planet(29000, 0);
        $far = $this->planet(-20000, 0);

        $find = fn () => collect(range(1, 20))->map(fn () => Planet::findFreeCapital($inviter)->id)->unique()->values()->all();

        $this->assertEquals([$near->id], $find());
        $near->delete();
        $this->assertEquals([$next->id], $find());
        $next->delete();
        $this->assertEquals([$far->id], $find());

        // The friend has no planet yet.
        User::whereKey($inviter)->update(['capital_id' => null]);
        $this->assertEquals([$far->id], $find());
    }

    public function testFull()
    {
        $this->assertNull(Planet::findFreeCapital());

        // A place next to somebody is better than none.
        $this->home(0, 0);
        $last = $this->planet(50, 50);

        $this->assertEquals([$last->id], $this->found());
    }
}
