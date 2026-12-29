<?php

namespace Tests\Feature\Api;

use App\Game\PresetManager;
use App\Models\FleetPreset;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;

class OriginTest extends FleetTestCase
{
    protected $colony;

    protected function setUp(): void
    {
        parent::setUp();

        // The colony is nearer to the enemy and has the only ships.
        $this->colony = $this->planet(2500);
        $this->player->occupy($this->colony);
        Population::where('planet_id', $this->player->capital_id)->update(['quantity' => 0]);
        Population::updateOrCreate(['planet_id' => $this->colony->id, 'unit_id' => $this->fighter->id], ['quantity' => 40]);
    }

    public function testOriginsShowAllOwnPlanetsTheNearestFirst()
    {
        $data = $this->by($this->player)->getJson("/api/movement/origins/{$this->enemy->capital_id}")->assertOk()->json();

        $this->assertEquals([$this->colony->id, $this->player->capital_id], array_column($data['planets'], 'id'));
        $this->assertLessThan($data['planets'][1]['travel_time'], $data['planets'][0]['travel_time']);
        $this->assertEquals(40, collect($data['planets'][0]['units'])->firstWhere('id', $this->fighter->id)['quantity']);

        // The target is never the start.
        $this->assertEquals([$this->player->capital_id], array_column(
            $this->getJson("/api/movement/origins/{$this->colony->id}")->json('planets'), 'id'
        ));
    }

    public function testAttackStartsFromTheChosenPlanet()
    {
        $url = "/api/movement/attack/{$this->enemy->capital_id}";
        $data = ['quantity' => [$this->fighter->id => 15]];

        $this->by($this->player)->postJson($url, $data)->assertStatus(400);
        $this->by($this->player)->postJson($url, $data + ['planet_id' => $this->ally->capital_id])->assertStatus(404);
        $this->by($this->player)->postJson($url, $data + ['planet_id' => $this->colony->id])->assertOk();

        $movement = Movement::latest('id')->first();
        $this->assertEquals([$this->colony->id, $this->enemy->capital_id], [$movement->start_id, $movement->end_id]);
        $this->assertEquals(25, Population::where('planet_id', $this->colony->id)->where('unit_id', $this->fighter->id)->value('quantity'));
        $this->assertEquals($this->player->capital_id, $this->player->fresh()->current_id);
    }

    public function testShipsFromAnotherPlanetCanSupportTheCurrentOne()
    {
        $data = ['quantity' => [$this->fighter->id => 10], 'planet_id' => $this->colony->id];

        $this->by($this->player)->postJson("/api/movement/support/{$this->colony->id}", $data)->assertStatus(400);
        $this->by($this->player)->postJson("/api/movement/support/{$this->player->capital_id}", $data)->assertOk();

        $this->assertEquals($this->colony->id, Movement::latest('id')->value('start_id'));
    }

    public function testPresets()
    {
        $url = '/api/movement/preset';
        $id = $this->fighter->id;

        $this->by($this->player)->postJson($url, ['name' => 'Leer', 'quantity' => [$id => 0, 9999 => 5]])->assertStatus(422);
        $this->postJson($url, ['name' => 'Stoß', 'quantity' => [$id => 5]])->assertOk();

        // The same name replaces the fleet.
        $presets = $this->postJson($url, ['name' => 'Stoß', 'quantity' => [$id => 8, 9999 => 5]])->assertOk()->json();
        $this->assertCount(1, $presets);
        $this->assertEquals([$id => 8], $presets[0]['quantity']);
        $this->assertCount(1, $this->getJson("/api/movement/origins/{$this->enemy->capital_id}")->json('presets'));

        for ($i = 1; $i < PresetManager::LIMIT; $i++) {
            $this->postJson($url, ['name' => "F{$i}", 'quantity' => [$id => 1]])->assertOk();
        }

        $this->postJson($url, ['name' => 'Zu viel', 'quantity' => [$id => 1]])->assertStatus(422);

        // Nobody else can delete it.
        $this->by($this->ally)->deleteJson("{$url}/{$presets[0]['id']}")->assertStatus(404);
        $this->by($this->player)->deleteJson("{$url}/{$presets[0]['id']}")->assertOk()->assertJsonCount(PresetManager::LIMIT - 1);
        $this->assertFalse(FleetPreset::whereKey($presets[0]['id'])->exists());
    }

    public function testEmpireShowsAllPlanets()
    {
        $this->fleet($this->enemy, $this->colony->id, Movement::TYPE_ATTACK, [$this->fighter->id => 5]);

        $planets = $this->by($this->player)->getJson('/api/planet/empire')->assertOk()->json('planets');

        $this->assertEquals([$this->player->capital_id, $this->colony->id], array_column($planets, 'id'));
        $this->assertTrue($planets[0]['is_capital']);
        $this->assertEquals([0, 1], array_column($planets, 'threats'));
        $this->assertEquals(40, $planets[1]['ships']);
        $this->assertEquals($this->colony->grids()->whereNull('building_id')->count(), $planets[1]['free']);
    }
}
