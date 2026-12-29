<?php

namespace Tests\Feature\Api;

use App\Game\AllianceManager;
use App\Game\EnemyManager;
use App\Game\MovementManager;
use App\Models\Enemy;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

abstract class EnemyTestCase extends AdminTestCase
{
    protected $other;

    protected $manager;

    protected $fighter;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();

        $this->manager = app(EnemyManager::class);
        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderBy('id')->first();
        $this->other = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->player->update(['energy' => 5000, 'last_login' => now()]);

        foreach (range(1, 12) as $i) {
            $this->planet(1200 + $i * 50);
        }

        foreach ([$this->player, $this->other] as $user) {
            Population::create(['planet_id' => $user->capital_id, 'unit_id' => $this->fighter->id, 'quantity' => 1000]);
        }
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function alliance()
    {
        $alliance = app(AllianceManager::class)->create($this->player->fresh(), ['name' => 'Sternenbund', 'tag' => 'STB', 'is_open' => true]);
        app(AllianceManager::class)->join($this->other, $alliance);

        return $alliance;
    }

    protected function attack(User $user, Enemy $enemy, $quantity)
    {
        $this->by($user)->postJson("/api/movement/attack/{$enemy->planet_id}", [
            'quantity' => [$this->fighter->id => $quantity],
        ])->assertOk();

        return Movement::orderByDesc('id')->first();
    }

    protected function finish(Movement $movement)
    {
        $movement->update(['ended_at' => now()]);
        app(MovementManager::class)->finish($movement->fresh());

        return Movement::orderByDesc('id')->first();
    }
}
