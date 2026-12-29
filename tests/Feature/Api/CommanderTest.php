<?php

namespace Tests\Feature\Api;

use App\Game\CommanderManager;
use App\Game\TaskManager;
use App\Models\Commander;
use App\Models\Movement;
use App\Models\Population;
use App\Models\User;

class CommanderTest extends FleetTestCase
{
    protected function commander($type, $level = 1, ?User $user = null)
    {
        return Commander::create([
            'user_id' => ($user ?: $this->player)->id, 'type' => $type, 'experience' => CommanderManager::threshold($level),
        ]);
    }

    protected function attack($quantity, $commander = null)
    {
        return $this->by($this->player)->postJson("/api/movement/attack/{$this->enemy->capital_id}", array_filter([
            'quantity' => [$this->fighter->id => $quantity], 'planet_id' => $this->player->capital_id, 'commander_id' => $commander?->id,
        ]));
    }

    public function testCollection()
    {
        $this->by($this->player);
        $state = $this->getJson('/api/commander')->assertOk()->json();

        $this->assertCount(count(CommanderManager::COMMANDERS), $state['commanders']);
        $this->assertTrue($state['is_first']);

        // The first one is a present, but only a common one.
        $this->postJson('/api/commander/nova')->assertStatus(422);
        $this->postJson('/api/commander/unknown')->assertNotFound();
        $state = $this->postJson('/api/commander/falk')->assertOk()->json();
        $falk = collect($state['commanders'])->firstWhere('type', 'falk');

        $this->assertSame(1, $falk['level']);
        $this->assertEquals(5, $falk['effects']['speed']);
        $this->assertFalse($falk['abilities'][1]['is_active']);

        $this->postJson('/api/commander/falk')->assertStatus(422);
        $this->postJson('/api/commander/zara')->assertStatus(422);

        User::whereKey($this->player->id)->update(['commander_traces' => 60]);
        $this->postJson('/api/commander/zara')->assertOk()->assertJsonPath('traces', 20);

        // Only the traces for the next level are used.
        $state = $this->postJson('/api/commander/falk/train')->assertOk()->assertJsonPath('traces', 10)->json();
        $this->assertSame(2, collect($state['commanders'])->firstWhere('type', 'falk')['level']);
        $this->postJson('/api/commander/nova/train')->assertNotFound();
    }

    public function testTraces()
    {
        app(TaskManager::class)->track($this->player->fresh(), TaskManager::EXPEDITION);
        $this->assertEquals(3, $this->player->fresh()->commander_traces);

        config(['game.commander.trace_factor' => 2]);
        app(TaskManager::class)->track($this->player->fresh(), TaskManager::BOSS);
        app(TaskManager::class)->track($this->player->fresh(), TaskManager::TRAIN);
        $this->assertEquals(23, $this->player->fresh()->commander_traces);
    }

    public function testSpeed()
    {
        $this->attack(10)->assertOk();
        $this->attack(10, $this->commander('falk', 10))->assertOk();

        [$normal, $fast] = Movement::orderBy('id')->get()->map->remaining->all();

        $this->assertEqualsWithDelta($normal / 1.185, $fast, 2);
    }

    public function testCommanderFliesOnlyOnce()
    {
        $commander = $this->commander('nova');
        $foreign = $this->commander('falk', 1, $this->enemy);
        Population::where('planet_id', $this->enemy->capital_id)->update(['quantity' => 2]);

        $this->attack(10, $foreign)->assertStatus(422);
        $this->attack(10, $commander)->assertOk();
        $this->assertSame(1, Movement::count());
        $this->assertEquals(Movement::first()->id, $commander->fresh()->movement_id);
        $this->attack(10, $commander)->assertStatus(422);
        $this->assertSame(1, Movement::count());

        $this->getJson('/api/fleet')->assertOk()->assertJsonPath('own.0.commander.level', 1);

        // The fight is over, the commander leads the fleet home and is free again.
        $this->travelTo(Movement::first()->ended_at->addSecond());
        $this->finishAll();
        $return = Movement::first();
        $this->assertEquals(Movement::TYPE_SUPPORT, $return->type);
        $this->assertEquals($return->id, $commander->fresh()->movement_id);

        $this->travelTo($return->ended_at->addSecond());
        $this->finishAll();
        $this->assertSame(0, Movement::count());
        $this->attack(10, $commander)->assertOk();
    }

    public function testBattle()
    {
        $commander = $this->commander('nova', 10);
        $this->attack(100, $commander)->assertOk();
        $this->travelTo(Movement::first()->ended_at->addSecond());
        $this->finishAll();

        // Equal fleets, but the commander makes the difference.
        $this->assertSame(0, $this->quantity($this->enemy));
        $this->assertGreaterThan(0, $this->quantity($this->player) + (int) Movement::first()?->units->sum('pivot.quantity'));
        $this->assertGreaterThan(CommanderManager::threshold(10), $commander->fresh()->experience);
        $this->assertNull($commander->fresh()->rests_until);
    }

    public function testRestAfterLoss()
    {
        $commander = $this->commander('falk');
        $this->attack(5, $commander)->assertOk();
        $this->travelTo(Movement::first()->ended_at->addSecond());
        $this->finishAll();

        $this->assertSame(0, Movement::count());
        $this->assertTrue($commander->fresh()->isResting());
        $this->attack(5, $commander)->assertStatus(422);

        $this->travel(3)->hours();
        $this->attack(5, $commander)->assertOk();
    }

    public function testRescue()
    {
        $manager = app(CommanderManager::class);
        $fleet = $this->fleet($this->player, $this->enemy->capital_id, Movement::TYPE_ATTACK, [$this->fighter->id => 50]);
        $this->commander('iris', 10)->update(['movement_id' => $fleet->id]);

        $this->assertEqualsWithDelta(.195, $manager->bonus($fleet, CommanderManager::RESCUE), .001);
        $this->assertEqualsWithDelta(.095, $manager->bonus($fleet, CommanderManager::DEFENSE), .03);

        config(['game.commander.is_enabled' => false]);
        $this->assertEquals(0, $manager->bonus($fleet, CommanderManager::RESCUE));
        $this->by($this->player)->getJson('/api/commander')->assertNotFound();
    }

    public function testGuardOfAnAlly()
    {
        $this->unite($this->player, $this->ally);
        $commander = $this->commander('brom');

        $this->by($this->player)->postJson("/api/fleet/guard/{$this->ally->capital_id}", [
            'planet_id' => $this->player->capital_id, 'quantity' => [$this->fighter->id => 10], 'commander_id' => $commander->id,
        ])->assertOk();

        $this->assertEquals(Movement::first()->id, $commander->fresh()->movement_id);
        $this->getJson('/api/commander')->assertOk();
    }

    public function testEveryFigureHasTexts()
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);
            $figures = trans('messages.commander.figures');
            $this->assertEqualsCanonicalizing(array_keys(CommanderManager::COMMANDERS), array_keys($figures));
        }

        foreach (array_keys(CommanderManager::ABILITIES) as $ability) {
            $this->assertArrayHasKey($ability, CommanderManager::ICONS);
        }

    }
}
