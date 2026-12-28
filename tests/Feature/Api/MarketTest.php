<?php

namespace Tests\Feature\Api;

use App\Game\MarketManager;
use App\Models\MarketOffer;
use App\Models\Message;
use App\Models\Population;
use App\Models\Resource;
use App\Models\Stock;
use App\Models\Unit;
use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class MarketTest extends AdminTestCase
{
    protected $buyer;

    protected $resource;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        config()->set('game.market.has_delivery', false);

        $this->buyer = $this->start(User::factory()->create(['username' => 'anna']), 1100);
        $this->resource = Resource::where('id', '!=', $this->player->capital->resource_id)->orderBy('id')->first();

        foreach ([$this->player, $this->buyer] as $user) {
            User::whereKey($user->id)->toBase()->update(['energy' => 5000, 'production_rate' => 0]);
            $user->resources()->detach($this->resource->id);
            Stock::where('planet_id', $user->capital_id)->where('resource_id', $this->resource->id)->delete();
        }

        Stock::create(['planet_id' => $this->player->capital_id, 'resource_id' => $this->resource->id, 'quantity' => 500]);
    }

    protected function by(User $user)
    {
        Passport::actingAs($user->fresh());

        return $this;
    }

    protected function sell(array $values = [])
    {
        return $this->by($this->player)->postJson('/api/market', $values + [
            'kind' => 'resource', 'id' => $this->resource->id, 'quantity' => 400, 'price' => 1000,
        ]);
    }

    protected function onMothership(User $user)
    {
        return (int) $user->resources()->find($this->resource->id)?->pivot->quantity;
    }

    public function testSellAndBuy()
    {
        $this->sell()->assertOk();
        $this->assertEquals(100, $this->player->capital->findStockByResource($this->resource)->quantity);

        $offer = MarketOffer::sole();
        $this->getJson('/api/market')->assertOk()->assertJsonPath('offers.data', [])->assertJsonPath('own_count', 1);
        $this->getJson('/api/market?own=1')->assertJsonPath('offers.data.0.is_own', true)->assertJsonPath('offers.data.0.income', 950);
        $this->postJson("/api/market/{$offer->id}/buy")->assertStatus(422);

        $this->by($this->buyer)->getJson('/api/market?sort=price&item=resource-'.$this->resource->id)
            ->assertJsonPath('offers.data.0.price', 1000)->assertJsonPath('offers.data.0.unit_price', 2.5);
        $this->getJson('/api/market?item=unit')->assertJsonPath('offers.data', []);
        $this->getJson('/api/market?item=user_id')->assertStatus(422);

        $this->postJson("/api/market/{$offer->id}/buy")->assertOk();
        $this->postJson("/api/market/{$offer->id}/buy")->assertStatus(422);

        $this->assertSame(400, $this->onMothership($this->buyer));
        $this->assertSame(4000, (int) $this->buyer->fresh()->energy);
        $this->assertSame(5950, (int) $this->player->fresh()->energy);
        $this->assertSame([1, 1], UserActivity::where('type', 'market')->pluck('count')->all());
        $this->assertStringContainsString('950', Message::where('recipient_id', $this->player->id)->sole()->message);
        $this->assertSame(0, MarketOffer::count());
    }

    public function testLimits()
    {
        $this->sell(['quantity' => 501])->assertJsonValidationErrors('quantity');
        $this->sell(['quantity' => 0])->assertJsonValidationErrors('quantity');
        $this->sell(['price' => 1])->assertJsonValidationErrors('price');
        $this->sell(['price' => 900000])->assertJsonValidationErrors('price');
        $this->sell(['id' => 999])->assertJsonValidationErrors('id');
        $this->sell(['kind' => 'user'])->assertJsonValidationErrors('kind');
        $this->assertSame(0, MarketOffer::count());

        config()->set('game.market.offer_limit', 1);
        $this->sell(['quantity' => 100, 'price' => 200])->assertOk();
        $this->sell(['quantity' => 100, 'price' => 200])->assertJsonValidationErrors('offer');

        $offer = MarketOffer::sole();
        User::whereKey($this->buyer->id)->toBase()->update(['energy' => 100]);
        $this->by($this->buyer)->postJson("/api/market/{$offer->id}/buy")->assertJsonValidationErrors('offer');
        $this->deleteJson("/api/market/{$offer->id}")->assertStatus(422);

        config()->set('game.market.is_enabled', false);
        User::whereKey($this->buyer->id)->toBase()->update(['energy' => 9000]);
        $this->by($this->buyer)->postJson("/api/market/{$offer->id}/buy")->assertStatus(422);
        $this->by($this->player)->deleteJson("/api/market/{$offer->id}")->assertOk();
        $this->assertSame(100, $this->onMothership($this->player));
    }

    public function testUnitsAndExpiry()
    {
        $unit = Unit::where('type', Unit::TYPE_FIGHTER)->orderBy('id')->first();
        Population::create(['planet_id' => $this->player->capital_id, 'unit_id' => $unit->id, 'quantity' => 10]);
        $this->sell(['kind' => 'unit', 'id' => $unit->id, 'quantity' => 6, 'price' => 6 * $unit->train_cost])->assertOk();
        $this->assertSame(4, (int) $this->player->capital->findPopulationByUnit($unit)->quantity);

        $this->artisan('market:run')->assertSuccessful();
        $this->assertSame(1, MarketOffer::count());

        MarketOffer::query()->update(['expires_at' => now()->subSecond()]);
        $this->by($this->buyer)->postJson('/api/market/'.MarketOffer::value('id').'/buy')->assertStatus(422);
        $this->artisan('market:run')->assertSuccessful();

        $this->assertSame(0, MarketOffer::count());
        $this->assertSame(6, (int) $this->player->units()->find($unit->id)->pivot->quantity);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());
    }

    public function testBots()
    {
        $manager = app(MarketManager::class);
        User::whereKey($this->buyer->id)->toBase()->update(['is_bot' => true, 'energy' => 100000]);

        // Too expensive for a bot.
        $this->sell(['price' => 1500])->assertOk();
        $manager->buyAsBot($this->buyer->fresh());
        $this->assertSame(1, MarketOffer::count());

        $offer = MarketOffer::sole();
        $offer->update(['price' => (int) ($manager->value($this->resource) * 400)]);
        $manager->buyAsBot($this->buyer->fresh());
        $this->assertSame(0, MarketOffer::count());
        $this->assertSame(400, $this->onMothership($this->buyer));

        Stock::create(['planet_id' => $this->buyer->capital_id, 'resource_id' => $this->resource->id, 'quantity' => 800]);
        foreach (range(1, 4) as $i) {
            $manager->sellAsBot($this->buyer->fresh());
        }
        $this->assertSame(MarketManager::BOT_OFFER_LIMIT, MarketOffer::count());
        foreach (MarketOffer::with('resource')->get() as $offer) {
            $this->assertGreaterThan($manager->value($offer->item) * $offer->quantity * MarketManager::BOT_BUY_FACTOR, $offer->price);
        }
    }
}
