<?php

namespace Tests\Feature\Api;

use App\Game\ContractManager;
use App\Game\FairnessManager;
use App\Game\MarketManager;
use App\Game\MovementManager;
use App\Models\Alliance;
use App\Models\Contract;
use App\Models\Message;
use App\Models\Movement;
use App\Models\News;
use App\Models\Population;
use App\Models\Resource;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class ContractTest extends AdminTestCase
{
    protected $other;

    protected $target;

    protected $resource;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config()->set('game.market.has_delivery', false);
        $this->freezeSecond();

        $this->other = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->target = $this->start(User::factory()->create(['username' => 'ziel']), 1300);
        $this->resource = Resource::where('id', '!=', $this->player->capital->resource_id)->orderBy('id')->first();

        foreach ([$this->player, $this->other, $this->target] as $user) {
            User::whereKey($user->id)->toBase()->update(['energy' => 5000, 'production_rate' => 0]);
            $user->resources()->detach($this->resource->id);
            Stock::where('planet_id', $user->capital_id)->where('resource_id', $this->resource->id)->delete();
        }

        Stock::create(['planet_id' => $this->other->capital_id, 'resource_id' => $this->resource->id, 'quantity' => 500]);
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function request(array $values = [])
    {
        return $this->by($this->player)->postJson('/api/contract', $values + [
            'type' => 'delivery', 'kind' => 'resource', 'id' => $this->resource->id, 'quantity' => 300, 'reward' => 1000,
        ]);
    }

    protected function energy(User $user)
    {
        return (int) $user->fresh()->energy;
    }

    public function testDeliveryInParts()
    {
        $this->request()->assertOk();
        $this->assertSame(4000, $this->energy($this->player));

        $contract = Contract::sole();
        $this->getJson('/api/contract')->assertOk()->assertJsonPath('contracts.data', [])->assertJsonPath('own_count', 1);
        $this->getJson('/api/contract?own=1')->assertJsonPath('contracts.data.0.is_own', true);
        $this->postJson("/api/contract/{$contract->id}/deliver", ['quantity' => 10])->assertStatus(422);

        $this->by($this->other)->getJson('/api/contract?type=delivery')->assertOk()
            ->assertJsonPath('contracts.data.0.remaining', 300)
            ->assertJsonPath('contracts.data.0.income', 950);

        $url = "/api/contract/{$contract->id}/deliver";
        $this->postJson($url, ['quantity' => 301])->assertStatus(422);
        $this->postJson($url, ['quantity' => 100])->assertOk();
        // A third of 1000 without the fee of 5 percent.
        $this->assertSame(5000 + 316, $this->energy($this->other));
        $this->assertSame(100, (int) $this->player->resources()->find($this->resource->id)->pivot->quantity);

        $this->postJson($url, ['quantity' => 200])->assertOk();
        $this->assertSame(0, Contract::count());
        $this->assertSame(5000 + 316 + 633, $this->energy($this->other));
        $this->assertSame(300, (int) $this->player->resources()->find($this->resource->id)->pivot->quantity);
        $this->assertSame(4000, $this->energy($this->player));
        $this->assertEquals(200, $this->other->capital->findStockByResource($this->resource)->quantity);
        $this->assertSame(2, Message::where('recipient_id', $this->player->id)->count());
        $this->postJson($url, ['quantity' => 1])->assertStatus(422);
    }

    public function testCancelAndExpire()
    {
        $this->request()->assertOk();
        $contract = Contract::sole();
        $this->by($this->other)->postJson("/api/contract/{$contract->id}/deliver", ['quantity' => 150])->assertOk();
        $this->deleteJson("/api/contract/{$contract->id}")->assertStatus(422);

        $this->by($this->player)->deleteJson("/api/contract/{$contract->id}")->assertOk();
        $this->assertSame(4500, $this->energy($this->player));

        $this->request()->assertOk();
        $this->assertSame(0, app(ContractManager::class)->run());
        $this->travel(4)->days();
        $this->by($this->other)->getJson('/api/contract')->assertJsonPath('contracts.data', []);
        $this->assertSame(1, app(ContractManager::class)->run());
        $this->assertSame(4500, $this->energy($this->player));
    }

    public function testLimits()
    {
        $this->request(['reward' => 1])->assertStatus(422)->assertJsonValidationErrors('reward');
        $this->request(['reward' => 900000])->assertStatus(422)->assertJsonValidationErrors('reward');
        $this->request(['quantity' => 3000, 'reward' => 5001])->assertStatus(422)->assertJsonValidationErrors('reward');

        config(['game.contract.limit' => 1]);
        $this->request()->assertOk();
        $this->request()->assertStatus(422)->assertJsonValidationErrors('contract');

        config(['game.contract.is_enabled' => false]);
        $this->by($this->other)->postJson('/api/contract/'.Contract::sole()->id.'/deliver', ['quantity' => 1])->assertStatus(422);
        $this->by($this->player)->deleteJson('/api/contract/'.Contract::sole()->id)->assertOk();
        $this->request()->assertStatus(422);
    }

    public function testScout()
    {
        $scout = ['type' => 'scout', 'planet_id' => $this->target->capital_id, 'reward' => 1000];

        $this->request(['planet_id' => $this->player->capital_id] + $scout)->assertJsonValidationErrors('planet_id');
        $this->request(['reward' => 50] + $scout)->assertJsonValidationErrors('reward');
        app(FairnessManager::class)->start($this->target);
        $this->request($scout)->assertJsonValidationErrors('planet_id');
        $this->target->update(['protected_until' => null]);
        $this->request($scout)->assertOk();

        // The target does not know anything about it.
        $this->by($this->target)->getJson('/api/contract')->assertJsonPath('contracts.data', []);

        Stock::updateOrCreate(['planet_id' => $this->target->capital_id, 'resource_id' => $this->resource->id], ['quantity' => 77]);
        $unit = Unit::findByType(Unit::TYPE_SCOUT);
        Population::updateOrCreate(['planet_id' => $this->other->capital_id, 'unit_id' => $unit->id], ['quantity' => 50]);
        $this->by($this->other)->getJson('/api/contract')->assertJsonPath('contracts.data.0.planet.username', 'ziel');
        $this->postJson("/api/movement/scout/{$this->target->capital_id}", ['quantity' => 50])->assertOk();
        app(MovementManager::class)->finish(Movement::first());

        $this->assertSame(0, Contract::count());
        $this->assertSame(5950, $this->energy($this->other));
        $this->assertSame(4000, $this->energy($this->player));

        $message = Message::where('recipient_id', $this->player->id)->sole()->message;
        $this->assertStringContainsString($this->resource->translation('name').': 77', $message);
        $this->assertStringContainsString('anna', $message);
    }

    public function testAlliesAreNoTargets()
    {
        $alliance = Alliance::create(['name' => 'Bund', 'tag' => 'BND']);
        $this->player->update(['alliance_id' => $alliance->id]);
        $this->target->update(['alliance_id' => $alliance->id]);

        $this->request(['type' => 'scout', 'planet_id' => $this->target->capital_id])->assertJsonValidationErrors('planet_id');
        $this->request(['type' => 'bounty', 'username' => 'ziel'])->assertJsonValidationErrors('username');

        Contract::create(['user_id' => $this->other->id, 'type' => 'scout', 'planet_id' => $this->target->capital_id, 'reward' => 100, 'expires_at' => now()->addDay()]);
        $this->getJson('/api/contract')->assertJsonPath('contracts.data', []);
    }

    public function testBounty()
    {
        $this->request(['type' => 'bounty', 'username' => 'niemand'])->assertJsonValidationErrors('username');
        $this->request(['type' => 'bounty', 'username' => 'ziel', 'reward' => 100])->assertJsonValidationErrors('reward');
        $this->request(['type' => 'bounty', 'username' => 'ziel', 'reward' => 1500])->assertOk();

        $this->assertSame(1500, $this->target->fresh()->bounty);
        $this->assertSame(3500, $this->energy($this->player));
        $this->assertSame(0, Contract::count());

        $message = Message::where('recipient_id', $this->target->id)->sole()->message;
        $this->assertStringNotContainsString($this->player->username, $message.News::where('type', 'placed')->sole()->body);

        // Level 1 allows 2000.
        $this->request(['type' => 'bounty', 'username' => 'ziel', 'reward' => 600])->assertJsonValidationErrors('reward');
        $this->assertSame(3500, $this->energy($this->player));
    }

    public function testBots()
    {
        $this->other->forceFill(['is_bot' => true])->save();
        $value = app(MarketManager::class)->value($this->resource);

        $this->request(['reward' => (int) ceil($value * 300 * 0.9)])->assertOk();
        app(ContractManager::class)->deliverAsBot($this->other->fresh());
        $this->assertSame(0, Contract::sole()->delivered);
        Contract::query()->delete();

        $this->request(['reward' => (int) ceil($value * 300 * 1.4)])->assertOk();
        app(ContractManager::class)->deliverAsBot($this->other->fresh());
        $this->assertSame(250, Contract::sole()->delivered);

        $this->other->update(['experience' => 100000, 'energy' => 50000]);
        app(ContractManager::class)->requestAsBot($this->other->fresh());
        app(ContractManager::class)->requestAsBot($this->other->fresh());
        $this->assertSame(1, Contract::where('user_id', $this->other->id)->count());
    }
}
