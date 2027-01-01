<?php

namespace Tests\Feature\Api;

use App\Game\AccountManager;
use App\Game\AdManager;
use App\Game\AwayManager;
use App\Game\ConstructionManager;
use App\Game\ShopManager;
use App\Http\Controllers\Web\LegalController;
use App\Models\AdView;
use App\Models\HouseAd;
use App\Models\AwayEntry;
use App\Models\Building;
use App\Models\Construction;
use App\Models\Grid;
use App\Models\Message;
use App\Models\Purchase;
use App\Models\Research;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class ShopTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        $this->freezeSecond();

        config([
            'mail.default' => 'array', 'mail.from.address' => 'spiel@example.com',
            'game.legal' => ['name' => 'Erika Muster', 'street' => 'Weg 1', 'city' => '12345 Ort', 'country' => 'Deutschland',
                'email' => 'post@example.com', 'phone' => null, 'imprint_text' => null, 'privacy_text' => null],
            'game.ads.is_enabled' => true, 'game.ads.client' => 'ca-pub-1234567890123456', 'game.ads.daily_limit' => 2,
            'game.shop.is_enabled' => true, 'game.shop.tax' => 'small',
            'game.shop.stripe_secret' => 'sk_live_geheim', 'game.shop.stripe_webhook_secret' => 'whsec_geheim',
            'game.shop.paypal_client' => 'client', 'game.shop.paypal_secret' => 'secret', 'game.shop.paypal_webhook' => 'WH1',
        ]);

        $this->player->update(['energy' => 1000000, 'last_energy_changed' => now(), 'solarion' => 2]);
        Passport::actingAs($this->player->fresh());
    }

    protected function solarion()
    {
        return (int) $this->player->fresh()->solarion;
    }

    protected function build($seconds)
    {
        $grid = Grid::where('planet_id', $this->player->capital_id)->whereNull('building_id')->where('type', Grid::TYPE_PLAIN)->first();

        return Construction::create([
            'grid_id' => $grid->id, 'level' => 1, 'ended_at' => now()->addSeconds($seconds),
            'building_id' => Building::where('type', Building::TYPE_PRODUCER)->value('id'),
        ]);
    }

    public function testSpeedup()
    {
        $construction = $this->build(9000);
        $url = "/api/speedup/construction/{$construction->grid_id}";

        // 2.5 hours are 1.5 hours after one Solarion.
        $this->postJson($url)->assertOk()->assertExactJson(['remaining' => 5400, 'solarion' => 1]);
        $this->postJson($url)->assertOk()->assertExactJson(['remaining' => 1800, 'solarion' => 0]);
        $this->postJson($url)->assertStatus(402);
        $this->assertSame(1800, (int) $construction->fresh()->remaining);

        $this->player->fresh()->update(['solarion' => 1]);
        $this->postJson($url)->assertOk()->assertJson(['remaining' => 0]);
        $this->assertNull($construction->fresh());
        $this->assertNotNull($construction->grid->fresh()->building_id);
        $this->postJson($url)->assertStatus(400);

        // Nobody can skip the time of another player.
        $construction = $this->build(9000);
        $other = $this->start(User::factory()->create(), 3000);
        $other->update(['solarion' => 5]);
        Passport::actingAs($other->fresh());
        $this->postJson("/api/speedup/construction/{$construction->grid_id}")->assertStatus(400);
        $this->assertSame(5, (int) $other->fresh()->solarion);
        $this->postJson('/api/speedup/movement/1')->assertNotFound();

        config(['game.speedup.is_enabled' => false]);
        $this->postJson($url)->assertNotFound();
    }

    public function testSpeedupOfResearches()
    {
        $unit = Unit::findByType(Unit::TYPE_FIGHTER);
        $research = new Research(['ended_at' => now()->addSeconds(4000)]);
        $research->user()->associate($this->player);
        $research->researchable()->associate($unit);
        $research->save();

        $this->postJson("/api/speedup/unit/{$unit->id}")->assertOk()->assertJson(['remaining' => 400]);
        $this->postJson("/api/speedup/resource/{$unit->id}")->assertStatus(400);
        $this->postJson("/api/speedup/unit/{$unit->id}")->assertOk()->assertJson(['remaining' => 0, 'solarion' => 0]);
        $this->assertSame(0, Research::count());

        $this->player->fresh()->update(['solarion' => 1]);
        $this->postJson('/api/technology/mining')->assertOk();
        $this->postJson('/api/speedup/technology/mining')->assertOk()->assertJson(['solarion' => 0]);
    }

    public function testAds()
    {
        $this->getJson('/api/shop')->assertOk()->assertJson(['ads' => ['is_enabled' => true, 'left' => 2]]);

        $token = $this->postJson('/api/shop/ad')->assertOk()->json('token');
        $this->postJson("/api/shop/ad/{$token}")->assertStatus(400);

        $this->travel(20)->seconds();
        $this->postJson("/api/shop/ad/{$token}")->assertOk()->assertJson(['solarion' => 3, 'ads' => ['left' => 1]]);
        $this->postJson("/api/shop/ad/{$token}")->assertStatus(400);

        $token = $this->postJson('/api/shop/ad')->json('token');
        $this->travel(20)->seconds();
        $this->postJson("/api/shop/ad/{$token}")->assertOk();
        $this->postJson('/api/shop/ad')->assertStatus(400);
        $this->assertSame([4, 2], [$this->solarion(), AdView::count()]);

        $this->travel(1)->days();
        $this->postJson('/api/shop/ad')->assertOk();

        $this->get('/ads.txt')->assertOk()->assertSee('google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0');
        config(['game.ads.client' => '']);
        $this->get('/ads.txt')->assertNotFound();
        $this->postJson('/api/shop/ad')->assertNotFound();
    }

    public function testHouseAds()
    {
        config(['game.ads.client' => '']);
        $this->getJson('/api/shop')->assertJson(['ads' => ['is_enabled' => false]]);
        $this->postJson('/api/shop/ad', ['source' => 'house'])->assertNotFound();

        $ad = ['name' => 'leiu', 'text' => 'Text', 'button' => 'Los', 'url' => 'https://example.com/', 'image' => 'banner-shop', 'seconds' => 10];
        HouseAd::create(['title' => 'Eins'] + $ad);
        HouseAd::create(['title' => 'Zwei'] + $ad);
        HouseAd::create(['title' => 'Aus', 'is_enabled' => false] + $ad);

        $this->getJson('/api/shop')->assertJson(['ads' => ['is_enabled' => true, 'has_google' => false, 'has_house' => true, 'house_percent' => 50, 'left' => 2]]);
        $this->postJson('/api/shop/ad')->assertNotFound();

        $before = $this->solarion();
        $titles = [];

        foreach ([1, 2] as $time) {
            $data = $this->postJson('/api/shop/ad', ['source' => 'house'])->assertOk()->json();
            $titles[] = $data['ad']['title'];
            $this->postJson("/api/shop/ad/{$data['token']}/click")->assertNoContent();
            $this->postJson("/api/shop/ad/{$data['token']}/click")->assertNoContent();
            $this->travel(6)->seconds();
            $this->postJson("/api/shop/ad/{$data['token']}")->assertStatus(400);
            $this->travel(5)->seconds();
            $this->postJson("/api/shop/ad/{$data['token']}")->assertOk();
        }

        // Not the same one twice.
        $this->assertEqualsCanonicalizing(['Eins', 'Zwei'], $titles);
        $this->assertSame($before + 2, $this->solarion());
        $this->assertEquals([2, 2], [HouseAd::sum('views'), HouseAd::sum('clicks')]);
        $this->postJson('/api/shop/ad', ['source' => 'house'])->assertStatus(400);

        config(['game.ads.house_enabled' => false]);
        $this->getJson('/api/shop')->assertJson(['ads' => ['is_enabled' => false]]);
    }

    public function testHouseAdsHaveRandomLengths()
    {
        config(['game.ads.daily_limit' => 1000]);
        $ad = ['name' => 'leiu', 'title' => 'Titel', 'text' => 'Text', 'button' => 'Los', 'url' => 'https://example.com/', 'image' => 'banner-shop'];

        foreach ([1, 2, 3] as $number) {
            HouseAd::create($ad + ['seconds' => 10]);
        }

        HouseAd::create($ad + ['seconds' => 15, 'video' => 'ad-leiu-15']);
        HouseAd::create($ad + ['seconds' => 30, 'video' => 'ad-leiu-30']);

        $counts = [];

        for ($i = 0; $i < 90; $i++) {
            $data = app(AdManager::class)->start($this->player, true)['ad'];
            $counts[$data['seconds']] = ($counts[$data['seconds']] ?? 0) + 1;
            $data['seconds'] === 10
                ? $this->assertNull($data['video'])
                : $this->assertStringContainsString("videos/ad-leiu-{$data['seconds']}.mp4", $data['video']);
            AdView::query()->delete();
        }

        // Every length is as likely, although there are more pictures.
        ksort($counts);
        $this->assertSame([10, 15, 30], array_keys($counts));
        $this->assertGreaterThan(10, min($counts));

        // A video has to be seen to the end.
        HouseAd::where('seconds', '!=', 30)->delete();
        $token = $this->postJson('/api/shop/ad', ['source' => 'house'])->json('token');
        $this->travel(20)->seconds();
        $this->postJson("/api/shop/ad/{$token}")->assertStatus(400);
        $this->travel(10)->seconds();
        $this->postJson("/api/shop/ad/{$token}")->assertOk();
    }

    public function testShopIsClosed()
    {
        $buy = ['pack' => 'crate', 'provider' => 'stripe', 'consent' => true];

        foreach (['game.shop.is_enabled' => false, 'game.shop.tax' => '', 'game.legal.name' => ''] as $key => $value) {
            $old = config($key);
            config([$key => $value]);
            $this->getJson('/api/shop')->assertOk()->assertJson(['providers' => [], 'missing' => []]);
            $this->postJson('/api/shop', $buy)->assertNotFound();
            config([$key => $old]);
        }

        // Only the administrator can use play money.
        config(['game.shop.stripe_secret' => 'sk_test_geheim', 'game.shop.paypal_is_test' => true]);
        $this->getJson('/api/shop')->assertJson(['providers' => []]);
        $this->postJson('/api/shop', $buy)->assertNotFound();
        $this->assertSame(['stripe', 'paypal'], app(ShopManager::class)->providers($this->admin));
        $this->assertSame(0, Purchase::count());
    }

    protected function stripeEvent($type, array $object, $secret = 'whsec_geheim', $time = null)
    {
        $body = json_encode(['type' => $type, 'data' => ['object' => $object]]);
        $time ??= time();

        return $this->call('POST', '/shop/meldung/stripe', [], [], [], [
            'HTTP_STRIPE_SIGNATURE' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$body}", $secret),
        ], $body);
    }

    public function testStripe()
    {
        Http::fake(['api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/x'])]);

        $this->postJson('/api/shop', ['pack' => 'crate', 'provider' => 'stripe'])->assertStatus(422);
        $this->postJson('/api/shop', ['pack' => 'nichts', 'provider' => 'stripe', 'consent' => true])->assertNotFound();
        $this->postJson('/api/shop', ['pack' => 'crate', 'provider' => 'stripe', 'consent' => true])
            ->assertOk()->assertExactJson(['url' => 'https://checkout.stripe.com/x']);

        $purchase = Purchase::sole();
        $this->assertSame([62, 999, 'open', 'cs_1'], [$purchase->solarion, $purchase->amount, $purchase->status, $purchase->reference]);
        Http::assertSent(fn (Request $request) => $request['line_items'][0]['price_data']['unit_amount'] == 999
            && $request['client_reference_id'] === $purchase->token && ! str_contains($request->body(), 'spieler'));

        $session = ['client_reference_id' => $purchase->token, 'payment_status' => 'paid', 'amount_total' => 999, 'currency' => 'eur', 'payment_intent' => 'pi_1'];

        // Forged, old, unpaid and wrong messages do not give anything.
        $this->stripeEvent('checkout.session.completed', $session, 'whsec_falsch')->assertStatus(400);
        $this->stripeEvent('checkout.session.completed', $session, 'whsec_geheim', time() - 1000)->assertStatus(400);
        $this->stripeEvent('checkout.session.completed', ['payment_status' => 'unpaid'] + $session)->assertNoContent();
        $this->stripeEvent('checkout.session.completed', ['amount_total' => 1] + $session)->assertNoContent();
        $this->assertSame(2, $this->solarion());

        // It is only given once.
        $this->stripeEvent('checkout.session.completed', $session)->assertNoContent();
        $this->stripeEvent('checkout.session.completed', $session)->assertNoContent();
        $this->assertSame([64, 'paid'], [$this->solarion(), $purchase->fresh()->status]);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->count());

        $mail = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        $this->assertStringContainsString('9,99 EUR', $mail->getTextBody());
        $this->assertStringContainsString('Erika Muster', $mail->getTextBody());

        $this->stripeEvent('charge.refunded', ['refunded' => false, 'payment_intent' => 'pi_1', 'amount' => 999])->assertNoContent();
        $this->assertSame(64, $this->solarion());
        $this->stripeEvent('charge.refunded', ['refunded' => true, 'payment_intent' => 'pi_1', 'amount' => 999])->assertNoContent();
        $this->stripeEvent('charge.dispute.created', ['payment_intent' => 'pi_1', 'amount' => 999])->assertNoContent();
        $this->assertSame([2, 'refunded'], [$this->solarion(), $purchase->fresh()->status]);
    }

    public function testStripeReturn()
    {
        Http::fake([
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_1', 'url' => 'https://checkout.stripe.com/x']),
            'api.stripe.com/v1/checkout/sessions/cs_1' => fn () => Http::response([
                'client_reference_id' => Purchase::sole()->token, 'payment_status' => 'paid', 'amount_total' => 199, 'currency' => 'eur',
            ]),
        ]);

        $this->postJson('/api/shop', ['pack' => 'handful', 'provider' => 'stripe', 'consent' => true])->assertOk();
        $this->get(route('shop_return', Purchase::sole()->token))->assertRedirect(route('home', ['shop' => 'paid']));
        $this->get(route('shop_return', Purchase::sole()->token))->assertRedirect(route('home', ['shop' => 'paid']));
        $this->assertSame(12, $this->solarion());
        $this->get(route('shop_return', 'x'))->assertNotFound();
    }

    public function testLimit()
    {
        Purchase::create([
            'user_id' => $this->player->id, 'token' => 'a', 'provider' => 'stripe', 'pack' => 'crate', 'solarion' => 62,
            'amount' => 9500, 'currency' => 'EUR', 'status' => 'paid', 'paid_at' => now()->subDays(5),
        ]);

        $this->postJson('/api/shop', ['pack' => 'crate', 'provider' => 'stripe', 'consent' => true])->assertJsonValidationErrors('pack');

        // The purchase has to stay even without the account.
        Passport::actingAs($this->admin);
        app(AccountManager::class)->delete($this->player->fresh());
        $this->assertNull(Purchase::sole()->user_id);
    }

    public function testPayPal()
    {
        $capture = ['id' => 'CAP1', 'status' => 'COMPLETED', 'amount' => ['currency_code' => 'EUR', 'value' => '4.99']];
        $isValid = 'SUCCESS';

        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
            '*/v2/checkout/orders' => Http::response(['id' => 'ORDER1', 'links' => [['rel' => 'payer-action', 'href' => 'https://paypal.com/x']]]),
            '*/v2/checkout/orders/ORDER1' => Http::response(['id' => 'ORDER1', 'status' => 'APPROVED']),
            '*/v2/checkout/orders/ORDER1/capture' => Http::response(['purchase_units' => [['payments' => ['captures' => [$capture]]]]]),
            '*/v1/notifications/verify-webhook-signature' => function () use (&$isValid) {
                return Http::response(['verification_status' => $isValid]);
            },
        ]);

        $this->postJson('/api/shop', ['pack' => 'pouch', 'provider' => 'paypal', 'consent' => true])
            ->assertOk()->assertExactJson(['url' => 'https://paypal.com/x']);
        $this->get(route('shop_return', Purchase::sole()->token))->assertRedirect(route('home', ['shop' => 'paid']));
        $this->assertSame(30, $this->solarion());
        $this->assertSame('CAP1', Purchase::sole()->payment);

        $refund = ['event_type' => 'PAYMENT.CAPTURE.REFUNDED', 'resource' => [
            'amount' => ['currency_code' => 'EUR', 'value' => '4.99'],
            'links' => [['rel' => 'up', 'href' => 'https://api-m.paypal.com/v2/payments/captures/CAP1']],
        ]];
        $headers = ['PAYPAL-TRANSMISSION-SIG' => 'x'];

        $isValid = 'FAILURE';
        $this->postJson('/shop/meldung/paypal', $refund)->assertStatus(400);
        $this->postJson('/shop/meldung/paypal', $refund, $headers)->assertStatus(400);
        $this->assertSame(30, $this->solarion());

        $isValid = 'SUCCESS';
        $this->postJson('/shop/meldung/paypal', $refund, $headers)->assertNoContent();
        $this->assertSame([2, 'refunded'], [$this->solarion(), Purchase::sole()->status]);
        $this->postJson('/shop/meldung/geld', $refund)->assertNotFound();
    }

    public function testAway()
    {
        $manager = app(AwayManager::class);
        $this->player->fresh()->update(['is_tutorial_hidden' => true]);
        Passport::actingAs($this->player->fresh());

        $this->getJson('/api/sync')->assertOk()->assertJson(['is_away' => false]);
        $this->getJson('/api/away')->assertOk()->assertExactJson(['away' => null]);

        // What happens now is seen by the player.
        app(ConstructionManager::class)->finish($this->build(0));
        $this->assertSame(0, AwayEntry::count());

        $construction = $this->build(100);
        $this->travel(2)->hours();
        app(ConstructionManager::class)->finish($construction);

        Passport::actingAs($this->player->fresh());
        $this->getJson('/api/sync')->assertOk()->assertJson(['is_away' => true]);
        $this->getJson('/api/away')->assertOk()
            ->assertJson(['away' => ['seconds' => 7200, 'entry_count' => 1, 'battle_count' => 0, 'idle_count' => 1]]);

        $this->deleteJson('/api/away')->assertOk();
        $this->assertSame(0, AwayEntry::count());
        Passport::actingAs($this->player->fresh());
        $this->getJson('/api/away')->assertExactJson(['away' => null]);

        // Beginners are not disturbed.
        $this->player->fresh()->update(['is_tutorial_hidden' => false]);
        $this->travel(2)->hours();
        $user = $this->player->fresh();
        $manager->touch($user);
        $this->assertNotNull($user->away_since);
        $this->assertNull($manager->summary($user));
    }

    public function testLegalPages()
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach (['terms', 'withdrawal'] as $name) {
                $this->get(route($name))->assertOk()->assertSee('Erika Muster');
            }

            $this->get(route('privacy'))->assertSee('Stripe')->assertSee('Google Ireland');
        }

        $this->post(route('withdraw'), ['name' => 'Max', 'email' => 'max@example.com', 'number' => 7])
            ->assertRedirect(route('withdrawal'))->assertSessionHas('withdrawn');

        $recipients = app('mailer')->getSymfonyTransport()->messages()->map(fn ($mail) => $mail->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertSame(['post@example.com', 'max@example.com'], $recipients->all());

        config(['game.legal.name' => '']);
        $this->assertFalse(LegalController::isComplete());
        $this->post(route('withdraw'))->assertNotFound();
    }
}
