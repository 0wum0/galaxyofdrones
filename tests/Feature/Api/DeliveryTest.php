<?php

namespace Tests\Feature\Api;

use App\Game\CompletionManager;
use App\Game\FairnessManager;
use App\Models\Contract;
use App\Models\DiscordMessage;
use App\Models\MarketOffer;
use App\Models\Message;
use App\Models\Movement;
use App\Models\Population;
use App\Models\Resource;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class DeliveryTest extends AdminTestCase
{
    protected $buyer;

    protected $mercenary;

    protected $resource;

    protected $fighter;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        $this->freezeSecond();

        $this->buyer = $this->start(User::factory()->create(['username' => 'anna']), 9000);
        $this->mercenary = $this->start(User::factory()->create(['username' => 'soeldner']), 8900);
        $this->resource = Resource::where('id', '!=', $this->player->capital->resource_id)->orderBy('id')->first();
        $this->fighter = Unit::where('type', Unit::TYPE_FIGHTER)->orderByDesc('attack')->orderByDesc('speed')->first();
        Unit::where('type', Unit::TYPE_TRANSPORTER)->update(['speed' => 1]);

        foreach ([$this->player, $this->buyer, $this->mercenary] as $user) {
            User::whereKey($user->id)->toBase()->update(['energy' => 5000, 'production_rate' => 0]);
            $user->resources()->detach($this->resource->id);
            Population::updateOrCreate(['planet_id' => $user->capital_id, 'unit_id' => $this->fighter->id], ['quantity' => 100]);
        }

        Stock::updateOrCreate(['planet_id' => $this->player->capital_id, 'resource_id' => $this->resource->id], ['quantity' => 500]);
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function sale($seconds = 5000)
    {
        $this->by($this->player)->postJson('/api/market', [
            'kind' => 'resource', 'id' => $this->resource->id, 'quantity' => 400, 'price' => 1000,
        ])->assertOk();
        $this->by($this->buyer)->postJson('/api/market/'.MarketOffer::value('id').'/buy')->assertOk();

        $movement = Movement::where('type', Movement::TYPE_DELIVERY)->sole();
        $movement->update(['ended_at' => now()->addSeconds($seconds)]);

        return $movement;
    }

    protected function received()
    {
        return (int) $this->buyer->resources()->find($this->resource->id)?->pivot->quantity;
    }

    protected function finish($seconds)
    {
        $this->travel($seconds)->seconds();
        app(CompletionManager::class)->finishExpired(100);
    }

    protected function escort(User $user, Movement $movement, $quantity, $isMercenary = true)
    {
        return $this->by($user)->postJson("/api/fleet/{$movement->id}", [
            'planet_id' => $user->capital_id, 'quantity' => [$this->fighter->id => $quantity], 'is_mercenary' => $isMercenary,
        ]);
    }

    public function testDelivery()
    {
        $supply = app(FairnessManager::class)->fleetSupply($this->buyer->fresh());
        $movement = $this->sale();

        $this->assertSame(0, $this->received());
        $this->assertSame([$this->buyer->id, $this->player->capital_id, $this->buyer->capital_id], [$movement->user_id, $movement->start_id, $movement->end_id]);
        $this->assertSame(4, (int) $movement->units->sum('pivot.quantity'));
        $this->assertSame($supply, app(FairnessManager::class)->fleetSupply($this->buyer->fresh()));
        $this->by($this->buyer)->getJson("/api/fleet/{$movement->id}")->assertOk()->assertJsonPath('status', 'own')->assertJsonPath('can_hire', true);

        $this->finish(5001);
        $this->assertSame(400, $this->received());
        $this->assertSame(0, Movement::count());
        $this->assertEquals(0, $this->buyer->units()->where('type', Unit::TYPE_TRANSPORTER)->first()?->pivot->quantity);
    }

    public function testUnitsFlyOnTheirOwn()
    {
        $this->by($this->player)->postJson('/api/market', [
            'kind' => 'unit', 'id' => $this->fighter->id, 'quantity' => 10, 'price' => 10 * $this->fighter->train_cost,
        ])->assertOk();
        $this->by($this->buyer)->postJson('/api/market/'.MarketOffer::value('id').'/buy')->assertOk();
        $this->assertSame(10, (int) Movement::sole()->units->sole()->pivot->quantity);

        $this->finish(20000);
        $this->assertSame(10, (int) $this->buyer->units()->find($this->fighter->id)->pivot->quantity);
    }

    public function testHiredEscort()
    {
        $movement = $this->sale();
        $order = ['type' => 'escort', 'movement_id' => $movement->id, 'quantity' => 50, 'reward' => 1000];

        $this->escort($this->mercenary, $movement, 10)->assertJsonValidationErrors('fleet');
        $this->by($this->player)->postJson('/api/contract', $order)->assertJsonValidationErrors('contract');
        $this->by($this->buyer)->postJson('/api/contract', ['reward' => 1] + $order)->assertJsonValidationErrors('reward');
        $this->postJson('/api/contract', $order)->assertOk();
        $this->postJson('/api/contract', $order)->assertJsonValidationErrors('contract');
        $this->assertSame(3000, (int) $this->buyer->fresh()->energy);

        $this->by($this->mercenary)->getJson('/api/contract?type=escort')->assertOk()->assertJsonPath('contracts.data.0.convoy.id', $movement->id);
        $this->getJson("/api/fleet/{$movement->id}")->assertJsonPath('contract.reward', 1000);
        $this->escort($this->mercenary, $movement, 30)->assertOk();
        $this->by($this->buyer)->deleteJson('/api/contract/'.Contract::value('id'))->assertJsonValidationErrors('contract');

        $this->finish(4000);
        $this->assertTrue(Movement::where('type', Movement::TYPE_ESCORT)->sole()->is_joined);
        $this->artisan('contract:run');
        $this->assertSame(1, Contract::count());

        $this->finish(1001);
        // 30 of the 50 ships came, minus the fee.
        $this->assertSame(5000 + 570, (int) $this->mercenary->fresh()->energy);
        $this->assertSame(3400, (int) $this->buyer->fresh()->energy);
        $this->assertSame(0, Contract::count());
        $this->assertSame(1, Message::where('recipient_id', $this->mercenary->id)->count());
        $this->assertSame(400, $this->received());
    }

    public function testMissingEscortIsRefunded()
    {
        $movement = $this->sale();
        $this->postJson('/api/contract', ['type' => 'escort', 'movement_id' => $movement->id, 'quantity' => 5, 'reward' => 1000])->assertOk();
        $this->finish(5001);
        $this->assertSame(4000, (int) $this->buyer->fresh()->energy);
    }

    public function testDiscordAboutNewOffers()
    {
        $this->buyer->update(['discord_webhook' => 'https://discord.com/api/webhooks/12345678/'.str_repeat('a', 30), 'discord_types' => ['offer']]);
        $this->sale();
        $this->assertSame([$this->buyer->id], DiscordMessage::pluck('user_id')->all());
    }
}
