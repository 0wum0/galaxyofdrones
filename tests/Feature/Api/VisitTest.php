<?php

namespace Tests\Feature\Api;

use App\Models\Building;
use App\Models\Grid;
use App\Models\Planet;

class VisitTest extends FleetTestCase
{
    protected $planet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->planet = $this->enemy->capital;
    }

    protected function build($type, $attributes)
    {
        $grid = $this->planet->grids()->where('type', Grid::TYPE_PLAIN)->whereNull('building_id')->first();
        $grid->update(['building_id' => Building::where('type', $type)->first()->id] + $attributes);

        return $grid->fresh();
    }

    protected function visit($user)
    {
        return $this->by($user)->getJson("/api/planet/{$this->planet->id}/visit")->assertOk();
    }

    public function testStranger()
    {
        $container = $this->build(Building::TYPE_CONTAINER, ['level' => 7]);
        $gold = $this->build(Building::TYPE_CONTAINER, ['level' => 10, 'masterwork' => 3]);
        $defense = $this->build(Building::TYPE_DEFENSIVE, ['level' => 5]);

        $response = $this->visit($this->player)
            ->assertJsonPath('username', $this->enemy->username)
            ->assertJsonPath('is_friend', false)
            ->assertJsonMissingPath('resources')
            ->assertJsonMissingPath('units');
        $grids = collect($response->json('grids'))->keyBy('id');

        // The picture is right, but the exact level stays secret.
        $this->assertSame($container->building_id, $grids[$container->id]['building_id']);
        $this->assertSame(4, $grids[$container->id]['level']);
        $this->assertSame(3, $grids[$gold->id]['masterwork']);
        $this->assertCount($this->planet->grids()->count(), $grids);

        // The defense looks like a free field.
        $this->assertNull($grids[$defense->id]['building_id']);
        $this->assertNull($grids[$defense->id]['name']);
        $this->assertNull($grids[$defense->id]['level']);
    }

    public function testCompanion()
    {
        $this->planet = $this->ally->capital;
        $this->unite($this->player, $this->ally);
        $defense = $this->build(Building::TYPE_DEFENSIVE, ['level' => 5]);

        $grids = collect($this->visit($this->player)->assertJsonPath('is_friend', true)->json('grids'))->keyBy('id');

        $this->assertSame($defense->building_id, $grids[$defense->id]['building_id']);
    }

    public function testLimits()
    {
        $free = Planet::whereNull('user_id')->first();

        if ($free) {
            $this->by($this->player)->getJson("/api/planet/{$free->id}/visit")->assertNotFound();
        }

        config()->set('game.visit.is_enabled', false);
        $this->by($this->player)->getJson("/api/planet/{$this->planet->id}/visit")->assertNotFound();
    }
}
