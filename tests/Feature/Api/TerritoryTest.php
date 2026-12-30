<?php

namespace Tests\Feature\Api;

use App\Game\StateManager;
use App\Models\Alliance;
use App\Models\Message;
use App\Models\News;
use App\Models\Planet;
use App\Models\Territory;
use App\Models\User;

class TerritoryTest extends FleetTestCase
{
    /**
     * Move the planets away and give the capital of a player and some more to a square.
     */
    protected function settle(User $user, $count, $x = 20, $y = 10)
    {
        Planet::where('user_id', $user->id)->where('id', '!=', $user->capital_id)->delete();
        $user->capital->update(['x' => $x * 4096 + 50, 'y' => $y * 4096 + 50 + $user->id]);

        for ($i = 0; $i < $count; ++$i) {
            Planet::factory()->create(['user_id' => $user->id, 'x' => $x * 4096 + 100 + $user->id * 50 + $i, 'y' => $y * 4096 + 300]);
        }
    }

    protected function alliance(User $user, $tag)
    {
        $alliance = Alliance::create(['name' => "Allianz {$tag}", 'tag' => $tag, 'is_open' => true]);
        $user->update(['alliance_id' => $alliance->id, 'alliance_role' => Alliance::ROLE_LEADER]);

        return $alliance;
    }

    public function testOwner()
    {
        $first = $this->alliance($this->player, 'AAA');
        $second = $this->alliance($this->enemy, 'BBB');
        $this->settle($this->player, 0);
        $this->settle($this->enemy, 0);

        // The home planet alone is not enough.
        $this->artisan('territory:run');
        $this->assertSame(0, Territory::count());

        $this->settle($this->player, 1);
        app(StateManager::class)->syncPlanet($this->player->capital->fresh());
        $before = $this->player->capital->fresh();
        $this->artisan('territory:run');

        $territory = Territory::sole();
        $this->assertSame([20, 10, $first->id, 3, 'U-11'], [$territory->x, $territory->y, $territory->alliance_id, $territory->points, $territory->name]);

        $after = $this->player->capital->fresh();
        $this->assertSame(5, $after->territory_bonus);
        $this->assertSame((int) round($before->mining_rate * 1.05), $after->mining_rate);

        // With a draw nothing changes.
        $this->settle($this->enemy, 1);
        $this->artisan('territory:run');
        $this->assertSame($first->id, $territory->fresh()->alliance_id);
        $this->assertSame(0, $this->enemy->capital->fresh()->territory_bonus);

        $this->settle($this->enemy, 2);
        $this->artisan('territory:run');
        $this->assertSame($second->id, $territory->fresh()->alliance_id);
        $this->assertSame(0, $this->player->capital->fresh()->territory_bonus);
        $this->assertSame($before->mining_rate, $this->player->capital->fresh()->mining_rate);
        $this->assertSame(1, News::where('type', 'territory')->count());
        $this->assertStringContainsString('U-11', Message::where('recipient_id', $this->player->id)->latest('id')->first()->message);

        // Without the alliance nothing is left.
        $second->delete();
        $first->delete();
        $this->artisan('territory:run');
        $this->assertSame(0, Territory::count());
        $this->assertSame(0, Planet::where('territory_bonus', '>', 0)->count());
    }

    public function testDrawWithoutOwner()
    {
        $this->alliance($this->player, 'AAA');
        $this->alliance($this->enemy, 'BBB');
        $this->settle($this->player, 2);
        $this->settle($this->enemy, 2);
        $this->artisan('territory:run');
        $this->assertSame(0, Territory::count());
    }

    public function testShow()
    {
        $this->by($this->player)->getJson('/api/territory')->assertOk()
            ->assertJsonPath('territories', [])->assertJsonPath('alliances', null)->assertJsonPath('can_choose', false);
        $this->putJson('/api/territory', ['color' => 1])->assertStatus(400);

        $alliance = $this->alliance($this->player, 'AAA');
        $this->settle($this->player, 3);
        $this->artisan('territory:run');

        $this->by($this->player)->putJson('/api/territory', ['color' => 99])->assertStatus(422);
        $this->putJson('/api/territory', ['color' => 1])->assertOk()
            ->assertJsonPath("alliances.{$alliance->id}.color", '#ffb03c')
            ->assertJsonPath('ranking.0', ['alliance_id' => $alliance->id, 'count' => 1])
            ->assertJsonPath('home', ['x' => 20, 'y' => 10])
            // The border wraps around these planets.
            ->assertJsonCount(4, 'territories.0.planets')
            ->assertJsonPath('territories.0.planets', $this->player->planets()->orderBy('id')->get()->map(fn ($planet) => [$planet->x, $planet->y])->all());

        $this->getJson('/api/territory/20/10')->assertOk()
            ->assertJsonPath('name', 'U-11')->assertJsonPath('points.0.points', 5)->assertJsonPath('owner_id', $alliance->id);
        $this->getJson('/api/territory/1/1')->assertOk()->assertJsonPath('points', []);
        $this->getJson('/api/territory/32/1')->assertNotFound();

        config(['game.territory.is_enabled' => false]);
        $this->getJson('/api/territory')->assertNotFound();
        $this->artisan('territory:run');
        $this->assertSame(0, Territory::count());
        $this->assertSame(0, $this->player->capital->fresh()->territory_bonus);
    }
}
