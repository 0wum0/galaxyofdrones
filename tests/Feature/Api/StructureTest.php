<?php

namespace Tests\Feature\Api;

use App\Game\RepairManager;
use App\Game\StateManager;
use App\Game\SupportManager;
use App\Models\Building;
use App\Models\Grid;
use App\Models\Unit;
use App\Support\Appearance;
use App\Support\Structures;
use Illuminate\Support\Facades\Lang;

class StructureTest extends FleetTestCase
{
    protected function structure($name)
    {
        return Building::where('name->en', $name)->sole();
    }

    protected function build($name, $level = 10, $stars = 0)
    {
        $grid = $this->player->capital->grids()->where('type', Grid::TYPE_PLAIN)->whereNull('building_id')->first();
        $grid->update(['building_id' => $this->structure($name)->id, 'level' => $level]);
        $grid->forceFill(['masterwork' => $stars])->save();

        app(StateManager::class)->syncPlanet($this->player->capital->fresh());

        return $grid->fresh();
    }

    public function testAll()
    {
        $ids = Building::pluck('id');

        // It does not create anything twice.
        Structures::create();

        $this->assertEquals($ids, Building::pluck('id'));
        $this->assertFalse(Building::isBroken());

        $images = (array) Appearance::map()['building'];

        foreach (Structures::ALL as $name => $data) {
            $building = $this->structure($name);

            $this->assertSame($data[0], (int) ($images[$building->id] ?? $building->id));
            $this->assertSame($data[2], $building->parent->name['en'] ?? $building->parent->name);

            foreach (['de', 'tr', 'es', 'fr', 'pl'] as $locale) {
                $this->assertTrue(Lang::has($name, $locale, false), "{$name} {$locale}");
                $this->assertTrue(Lang::has(Structures::TEXTS[$name], $locale, false), "{$name} {$locale}");
            }
        }
    }

    public function testStorage()
    {
        $planet = $this->player->capital;
        app(StateManager::class)->syncPlanet($planet);
        [$capacity, $supply] = [$planet->fresh()->capacity, $planet->fresh()->supply];

        $this->build('Deep Storage');
        $this->build('Orbital Hangar');

        // The planet can have an own bonus.
        $this->assertGreaterThanOrEqual($capacity + 60000, $planet->fresh()->capacity);
        $this->assertGreaterThanOrEqual($supply + 60000, $planet->fresh()->supply);
    }

    public function testWorkshop()
    {
        $planet = $this->player->capital;
        app(StateManager::class)->syncPlanet($planet);
        $bonus = $planet->fresh()->construction_time_bonus;

        $this->build('Nano Workshop', 10, 5);

        $left = (1 - $planet->fresh()->construction_time_bonus) / (1 - $bonus);

        $this->assertLessThan(0.86, $left);
        $this->assertGreaterThan(0.75, $left);
    }

    public function testRefinery()
    {
        $planet = $this->player->capital;
        $planet->grids()->where('type', Grid::TYPE_RESOURCE)->first()
            ->update(['building_id' => Building::where('type', Building::TYPE_MINER)->first()->id, 'level' => 10]);
        app(StateManager::class)->syncPlanet($planet);
        $rate = $planet->fresh()->getRawOriginal('mining_rate');

        $this->build('Crystal Refinery');

        $this->assertGreaterThan(0, $rate);
        $this->assertEqualsWithDelta($rate * 1.2, $planet->fresh()->getRawOriginal('mining_rate'), 1);
    }

    public function testRepairDock()
    {
        $planet = $this->player->capital;
        $manager = app(RepairManager::class);
        $units = [[Unit::where('type', Unit::TYPE_FIGHTER)->first(), 100]];

        $this->build('Repair Dock');

        $this->assertEqualsWithDelta(0.4, $manager->rate(0.5, $units, planet: $planet), 0.0001);
        // A lost planet loses everything.
        $this->assertEquals(1, $manager->rate(1, $units, planet: $planet));

        // Even a lot of docks can not save everybody.
        foreach (range(1, 3) as $ignored) {
            $this->build('Repair Dock', 10, 5);
        }

        $this->assertEqualsWithDelta(0.3, $manager->rate(0.5, $units, planet: $planet), 0.0001);
    }

    public function testAcademy()
    {
        $manager = app(SupportManager::class);

        $this->assertEquals(1, $manager->researchFactor($this->player));

        $grid = $this->build('Research Academy', 5);
        $half = $manager->researchFactor($this->player);

        $grid->update(['level' => 10]);

        $this->assertLessThan(1, $half);
        $this->assertEqualsWithDelta(0.95, $manager->researchFactor($this->player), 0.0001);
        $this->assertEqualsWithDelta(0.95, $this->player->fresh()->researchFactor(), 0.0001);

        $this->by($this->player)->getJson("/api/upgrade/{$grid->id}")->assertOk()
            ->assertJsonPath('building.research_time_bonus', 0.05)
            ->assertJsonPath('building.masterwork', 0);
    }

    public function testConstruct()
    {
        $this->player->update(['energy' => 1000000000]);
        $grid = $this->player->capital->grids()->where('type', Grid::TYPE_PLAIN)->whereNull('building_id')->first();
        $academy = $this->structure('Research Academy');
        $url = "/api/construction/{$grid->id}";
        $names = fn () => collect($this->by($this->player)->getJson($url)->assertOk()->json('buildings'))->pluck('id');

        $this->player->capital->grids()->where('building_id', $academy->parent_id)->update(['building_id' => null, 'level' => null]);
        $this->assertNotContains($academy->id, $names());

        $other = $this->player->capital->grids()->where('type', Grid::TYPE_PLAIN)->whereNull('building_id')->where('id', '!=', $grid->id)->first();
        $other->update(['building_id' => $academy->parent_id, 'level' => 1]);

        $this->assertContains($academy->id, $names());
        $this->postJson("{$url}/{$academy->id}")->assertOk();
        $this->assertDatabaseHas('constructions', ['grid_id' => $grid->id, 'building_id' => $academy->id]);

        // The surface shows the names, the one of a building site too.
        $fields = collect($this->getJson('/api/planet')->assertOk()->json('grids'))->keyBy('id');
        $this->assertSame('Research Academy', $fields[$grid->id]['name']);
        $this->assertSame($other->fresh()->building->name['en'] ?? $other->fresh()->building->name, $fields[$other->id]['name']);
        $this->assertEmpty($fields->whereNull('building_id')->whereNull('construction')->pluck('name')->filter());
    }
}
