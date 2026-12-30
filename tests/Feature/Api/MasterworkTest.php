<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Game\NewsManager;
use App\Models\Building;
use App\Models\Grid;
use App\Models\News;
use App\Models\Upgrade;

class MasterworkTest extends FleetTestCase
{
    protected $grid;

    protected function setUp(): void
    {
        parent::setUp();

        $this->grid = $this->build(Building::TYPE_CONTAINER, 10);
        $this->player->update(['energy' => 1000000000]);
    }

    protected function build($type, $level)
    {
        $grid = $this->player->capital->grids()->where('type', Grid::TYPE_PLAIN)->whereNull('building_id')->first();
        $grid->update(['building_id' => Building::where('type', $type)->whereNotNull('capacity')->first()->id, 'level' => $level]);

        return $grid->fresh();
    }

    protected function url()
    {
        return "/api/upgrade/{$this->grid->id}";
    }

    public function testStars()
    {
        $capacity = $this->player->capital->fresh()->capacity;
        $base = $this->grid->building->capacity;
        $energy = $this->player->fresh()->energy;

        $state = $this->by($this->player)->getJson($this->url())->assertOk()
            ->assertJsonPath('upgrade', null)
            ->assertJsonPath('masterwork.stars', 0)
            ->json('masterwork.next');

        $this->assertSame(1, $state['star']);
        $this->postJson("{$this->url()}/star")->assertOk()->assertJsonPath('masterwork.stars', 0);
        // A second tap does not cost anything.
        $this->postJson("{$this->url()}/star")->assertBadRequest();
        $this->assertEqualsWithDelta($energy - $state['cost'], $this->player->fresh()->energy, 1);

        $this->travel($state['time'] + 1)->seconds();
        app(CompletionManager::class)->finishExpired();

        $this->assertEquals(1, $this->grid->fresh()->masterwork);
        $this->assertEquals(10, $this->grid->fresh()->level);
        $this->assertEqualsWithDelta($capacity + $base * 0.04, $this->player->capital->fresh()->capacity, 2);

        $this->getJson($this->url())->assertJsonPath('masterwork.next.star', 2)
            ->assertJsonPath('building.capacity', (int) round($base * 1.04));

        $news = News::where('type', 'masterwork')->sole();
        $this->assertStringContainsString($this->player->username, $news->body);
        $this->assertStringContainsString('star 1 of 5', $news->body);
        $this->assertStringNotContainsString(':', $news->body);
        $this->getJson('/api/news')->assertOk()->assertJsonPath('data.0.planet_id', $this->player->capital->id);
    }

    public function testNews()
    {
        $manager = app(NewsManager::class);

        // The same star is only news once, all stars always.
        $manager->masterwork($this->grid, 1);
        $manager->masterwork($this->grid, 1);
        $manager->masterwork($this->grid, 2);
        $manager->masterwork($this->grid, 5);
        $manager->masterwork($this->grid, 5);

        $this->assertSame(2, News::where('type', 'masterwork')->count());
        $this->assertSame(2, News::where('type', 'masterwork_complete')->count());

        $this->player->forceFill(['is_bot' => true])->save();
        $manager->masterwork($this->grid->fresh(), 5);
        $this->assertSame(4, News::count());
    }

    public function testCancel()
    {
        $energy = $this->player->fresh()->energy;

        $this->by($this->player)->postJson("{$this->url()}/star")->assertOk();
        $this->deleteJson($this->url())->assertOk();

        $this->assertEqualsWithDelta($energy, $this->player->fresh()->energy, 1);
        $this->assertSame(0, Upgrade::count());
        $this->assertEquals(0, $this->grid->fresh()->masterwork);
    }

    public function testLimits()
    {
        $this->by($this->enemy)->postJson("{$this->url()}/star")->assertForbidden();

        $this->grid->update(['masterwork' => 5]);
        $this->by($this->player)->postJson("{$this->url()}/star")->assertBadRequest();

        $this->grid->update(['masterwork' => 0]);
        $this->player->update(['energy' => 10]);
        $this->by($this->player)->postJson("{$this->url()}/star")->assertBadRequest();

        $this->player->update(['energy' => 1000000000]);
        $this->grid->update(['level' => 9]);
        $this->by($this->player)->postJson("{$this->url()}/star")->assertBadRequest();
        $this->getJson($this->url())->assertJsonPath('masterwork', null);

        $this->grid->update(['level' => 10]);
        config(['game.masterwork.is_enabled' => false]);
        $this->by($this->player)->postJson("{$this->url()}/star")->assertBadRequest();
        $this->getJson($this->url())->assertJsonPath('masterwork', null);
    }

    /**
     * The stars rest while the building is damaged and go with the building.
     */
    public function testDamage()
    {
        $this->grid->update(['masterwork' => 5]);
        $building = fn () => $this->grid->fresh()->currentBuilding();
        $best = $building()->capacity;

        $this->grid->fresh()->demolishBuilding(1);
        $this->assertEquals(5, $this->grid->fresh()->masterwork);
        $this->assertEquals(round($best / 1.2 * 0.81), $building()->capacity);
        $this->by($this->player)->getJson($this->url())->assertJsonPath('masterwork.is_resting', true);

        // The next level is a normal one.
        $this->postJson($this->url())->assertOk();
        $this->travel(30)->days();
        app(CompletionManager::class)->finishExpired();
        $this->assertEquals([10, 5], [$this->grid->fresh()->level, $this->grid->fresh()->masterwork]);
        $this->assertEquals($best, $building()->capacity);

        $this->grid->fresh()->demolishBuilding();
        $this->assertEquals([null, 0], [$this->grid->fresh()->building_id, $this->grid->fresh()->masterwork]);
    }

    /**
     * Even the best building needs some time.
     */
    public function testBonuses()
    {
        $values = ['level' => 10, 'masterwork' => 5];
        $value = fn ($type, $name) => Building::where('type', $type)->whereNotNull($name)->first()->applyModifiers($values)->{$name};

        $this->assertEqualsWithDelta(1 - 0.16 * 0.8, $value(Building::TYPE_TRAINER, 'train_time_bonus'), 0.001);
        $this->assertEqualsWithDelta(1 - 0.35 * 0.8, $value(Building::TYPE_TRADER, 'trade_time_bonus'), 0.001);
        $this->assertEquals(720, $value(Building::TYPE_MINER, 'mining_rate') / config('app.speed'));
        $this->assertEquals(720, $value(Building::TYPE_SCOUT, 'detection'));
    }
}
