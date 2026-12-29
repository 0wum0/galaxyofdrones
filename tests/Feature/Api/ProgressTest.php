<?php

namespace Tests\Feature\Api;

use App\Models\Building;
use App\Models\Construction;
use App\Models\Grid;
use App\Models\QueueItem;
use App\Models\Research;
use App\Models\Resource;
use App\Models\Training;
use App\Models\Unit;
use App\Models\Upgrade;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class ProgressTest extends AdminTestCase
{
    public function testIndex()
    {
        $this->freezeSecond();
        Passport::actingAs($this->player);

        $this->getJson('/api/progress')->assertOk()->assertExactJson(['builds' => [], 'researches' => [], 'trainings' => []]);

        [$site, $factory, $waiting] = Grid::where('planet_id', $this->player->capital_id)->whereNull('building_id')
            ->where('type', Grid::TYPE_PLAIN)->take(3)->get()->all();
        $trainer = Building::where('type', Building::TYPE_TRAINER)->firstOrFail();
        $unit = Unit::findByType(Unit::TYPE_SCOUT);

        $factory->update(['building_id' => $trainer->id, 'level' => 2]);
        $waiting->update(['building_id' => $trainer->id, 'level' => 4]);

        Construction::create(['grid_id' => $site->id, 'building_id' => $trainer->id, 'level' => 1, 'ended_at' => now()->addSeconds(500)]);
        Upgrade::create(['grid_id' => $factory->id, 'level' => 3, 'ended_at' => now()->addSeconds(100)]);
        QueueItem::create(['grid_id' => $factory->id]);
        QueueItem::create(['grid_id' => $waiting->id]);
        Training::create(['grid_id' => $factory->id, 'unit_id' => $unit->id, 'quantity' => 5, 'ended_at' => now()->addSeconds(60)]);
        QueueItem::create(['grid_id' => $factory->id, 'unit_id' => $unit->id, 'quantity' => 7]);
        $resource = Resource::firstOrFail();
        Research::create(['user_id' => $this->player->id, 'researchable_type' => Resource::class, 'researchable_id' => $resource->id, 'ended_at' => now()->addSeconds(300)]);
        $this->player->technologies()->create(['type' => 'mining', 'level' => 1, 'ended_at' => now()->addSeconds(200)]);

        // Nobody sees the buildings of the others.
        $other = Grid::where('planet_id', $this->planet(2000)->id)->firstOrFail();
        Construction::create(['grid_id' => $other->id, 'building_id' => $trainer->id, 'level' => 1, 'ended_at' => now()->addSeconds(5)]);

        $data = $this->getJson('/api/progress')->assertOk()->json();

        $this->assertSame([
            [$factory->id, 3, 100, 1], [$site->id, 1, 500, 0], [$waiting->id, 5, null, 0],
        ], array_map(fn ($build) => [$build['id'], $build['level'], $build['remaining'], $build['queue_count']], $data['builds']));
        $this->assertSame($trainer->translation('name'), $data['builds'][1]['name']);
        $this->assertSame([['technology', 2, 200], ['resource', null, 300]], array_map(
            fn ($research) => [$research['type'], $research['level'], $research['remaining']], $data['researches']
        ));
        $this->assertSame([[5, 60], [7, null]], array_map(
            fn ($training) => [$training['quantity'], $training['remaining']], $data['trainings']
        ));
    }
}
