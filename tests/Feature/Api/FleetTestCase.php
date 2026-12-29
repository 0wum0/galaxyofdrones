<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Game\FleetManager;
use App\Models\Alliance;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

abstract class FleetTestCase extends AdminTestCase
{
    protected $ally;

    protected $enemy;

    protected $fighter;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();
        config(['game.sensor.is_enabled' => false]);

        $this->ally = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->enemy = $this->start(User::factory()->create(['username' => 'boese']), 3000);

        // The fastest fighter has the speed 4.
        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderByDesc('attack')->orderByDesc('speed')->first();

        foreach ([$this->player, $this->ally, $this->enemy] as $user) {
            Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => 100]);
        }
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function unite(User ...$users)
    {
        $alliance = Alliance::create(['name' => 'Bund', 'tag' => 'BND']);

        foreach ($users as $user) {
            $user->update(['alliance_id' => $alliance->id]);
        }
    }

    protected function fleet(User $user, $endId, $type, array $units, $seconds = 5000, array $resources = [])
    {
        $movement = Movement::create([
            'start_id' => $user->capital_id, 'end_id' => $endId, 'user_id' => $user->id, 'type' => $type, 'ended_at' => now()->addSeconds($seconds),
        ]);

        foreach ($units as $id => $quantity) {
            $movement->units()->attach($id, ['quantity' => $quantity]);
        }

        foreach ($resources as $id => $quantity) {
            $movement->resources()->attach($id, ['quantity' => $quantity]);
        }

        return $movement->fresh();
    }

    protected function send(User $user, Movement $movement, $quantity, $unit = null)
    {
        return $this->by($user)->postJson("/api/fleet/{$movement->id}", [
            'planet_id' => $user->capital_id, 'quantity' => [($unit ?: $this->fighter)->id => $quantity],
        ]);
    }

    protected function finishAll()
    {
        app(CompletionManager::class)->finishExpired(100);
    }

    protected function quantity(User $user)
    {
        return (int) Population::where('planet_id', $user->capital_id)->where('unit_id', $this->fighter->id)->value('quantity')
            + (int) $user->units()->where('unit_id', $this->fighter->id)->first()?->pivot->quantity;
    }

    protected function transporter()
    {
        return Unit::findByType(Unit::TYPE_TRANSPORTER);
    }

    protected function relation(User $user, Movement $movement)
    {
        return app(FleetManager::class)->status($user->fresh(), $movement->fresh());
    }
}
