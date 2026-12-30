<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\Admin\SettingController;
use App\Models\AdView;
use App\Models\Message;
use App\Models\Purchase;
use App\Models\UserAchievement;
use App\Support\Payments\GooglePlay;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class GooglePlayTest extends AdminTestCase
{
    const APP = 'Mozilla/5.0 (Linux; Android 16; wv) Chrome/140 Mobile GalaxyOfDronesApp/2';

    protected static $key;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        $this->freezeSecond();

        if (! static::$key) {
            openssl_pkey_export(openssl_pkey_new(['private_key_bits' => 2048]), static::$key);
        }

        config([
            'mail.default' => 'array',
            'game.legal' => ['name' => 'Erika Muster', 'street' => 'Weg 1', 'city' => '12345 Ort', 'country' => 'Deutschland',
                'email' => 'post@example.com', 'phone' => null, 'imprint_text' => null, 'privacy_text' => null],
            'game.shop.is_enabled' => true, 'game.shop.tax' => 'small',
            'game.shop.stripe_secret' => 'sk_live_geheim', 'game.shop.stripe_webhook_secret' => 'whsec_geheim',
            'game.play.service_account' => $this->account(),
        ]);

        $this->player->update(['solarion' => 2]);
        Passport::actingAs($this->player->fresh());
    }

    protected function account()
    {
        return json_encode(['client_email' => 'spiel@example.iam.gserviceaccount.com', 'private_key' => static::$key]);
    }

    protected function agent($agent)
    {
        return $this->withHeader('User-Agent', $agent);
    }

    protected function solarion()
    {
        return (int) $this->player->fresh()->solarion;
    }

    public function testProviders()
    {
        $this->getJson('/api/shop')->assertJson(['providers' => ['stripe']])->assertJsonCount(1, 'providers');

        // The first app can not do it, and Google Play allows nothing else.
        $this->agent(str_replace('/2', '/1', static::APP))->getJson('/api/shop')->assertJsonCount(1, 'providers');
        $this->agent(static::APP)->getJson('/api/shop')->assertJson(['providers' => ['stripe', 'google']]);
        $this->agent(static::APP.' GooglePlay')->getJson('/api/shop')
            ->assertJson(['providers' => ['google'], 'packs' => [2 => ['product' => 'solarion_crate']]])->assertJsonCount(1, 'providers');
        $this->postJson('/api/shop', ['pack' => 'crate', 'provider' => 'stripe', 'consent' => true])->assertNotFound();

        config(['game.play.service_account' => '{"client_email": "x", "private_key": "x"}']);
        $this->getJson('/api/shop')->assertJson(['providers' => []]);
        $this->postJson('/api/shop/google', ['receipts' => ['x']])->assertNotFound();
        $this->postJson('/shop/meldung/google')->assertNotFound();
    }

    public function testPurchase()
    {
        $receipt = null;
        $isConsumed = false;
        $refunds = [];

        Http::fake([
            GooglePlay::TOKEN_URL => Http::response(['access_token' => 'token', 'expires_in' => 3600]),
            '*/purchases/productsv2/tokens/echt' => function () use (&$receipt) {
                return Http::response($receipt);
            },
            '*/purchases/productsv2/tokens/falsch' => Http::response([], 400),
            '*/purchases/products/solarion_crate/tokens/echt:consume' => function () use (&$isConsumed) {
                $isConsumed = true;

                return Http::response('');
            },
            '*/purchases/voidedpurchases*' => function () use (&$refunds) {
                return Http::response(['voidedPurchases' => $refunds]);
            },
        ]);

        $this->agent(static::APP);
        $this->postJson('/api/shop', ['pack' => 'crate', 'provider' => 'google'])->assertStatus(422);
        $data = $this->postJson('/api/shop', ['pack' => 'crate', 'provider' => 'google', 'consent' => true])->assertOk()->json();
        $purchase = Purchase::sole();
        $this->assertSame(['solarion_crate', $purchase->token, 64], [$data['product'], $data['token'], strlen($data['account'])]);

        $receipt = [
            'productLineItem' => [['productId' => 'solarion_crate', 'productOfferDetails' => ['quantity' => 1, 'refundableQuantity' => 1]]],
            'purchaseStateContext' => ['purchaseState' => 'PENDING'],
            'orderId' => 'GPA.1', 'obfuscatedExternalProfileId' => $purchase->token,
        ];

        $bring = fn ($receipts) => $this->postJson('/api/shop/google', ['receipts' => $receipts])->assertOk()->json('count');

        // Not paid, invented, for another pack or without a purchase.
        $this->assertSame(0, $bring(['echt', 'falsch']));
        $paid = ['purchaseStateContext' => ['purchaseState' => 'PURCHASED']] + $receipt;
        $receipt = ['productLineItem' => [['productId' => 'solarion_treasure']]] + $paid;
        $this->assertSame(0, $bring(['echt']));
        $receipt = ['obfuscatedExternalProfileId' => 'x'] + $paid;
        $this->assertSame(0, $bring(['echt']));
        $this->assertSame([2, false], [$this->solarion(), $isConsumed]);

        // It is only given once.
        $receipt = $paid;
        $this->assertSame(1, $bring(['echt']));
        $this->assertSame(1, $bring(['echt', 'echt']));
        $this->assertSame([64, true, 'paid', 'GPA.1'], [$this->solarion(), $isConsumed, $purchase->fresh()->status, $purchase->fresh()->payment]);
        $this->assertStringNotContainsString('9,99', Message::where('recipient_id', $this->player->id)->sole()->message);
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages());

        Http::assertSent(function (Request $request) {
            if ($request->url() !== GooglePlay::TOKEN_URL) {
                return false;
            }

            [$head, $body, $signature] = explode('.', $request['assertion']);
            $decode = fn ($text) => base64_decode(strtr($text, '-_', '+/'));

            return openssl_verify("{$head}.{$body}", $decode($signature), openssl_pkey_get_details(openssl_pkey_get_private(static::$key))['key'], OPENSSL_ALGO_SHA256) === 1
                && json_decode($decode($body), true)['scope'] === GooglePlay::SCOPE;
        });
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/applications/eu.galaxyofdrones.app/') && $request->hasHeader('Authorization', 'Bearer token'));

        $this->artisan('shop:run')->assertSuccessful();
        $this->assertSame(64, $this->solarion());
        $refunds = [['orderId' => 'GPA.9'], ['orderId' => 'GPA.1']];
        $this->artisan('shop:run')->assertSuccessful();
        $this->artisan('shop:run')->assertSuccessful();
        $this->assertSame([2, 'refunded'], [$this->solarion(), $purchase->fresh()->status]);

        // The old receipt is worthless now.
        $this->assertSame(0, $bring(['echt']));
        $this->assertSame(2, $this->solarion());
    }

    public function testAppAds()
    {
        config(['game.ads.house_enabled' => false]);
        $real = ['app' => 'ca-app-pub-1234567890123456~1234567890', 'unit' => 'ca-app-pub-1234567890123456/1234567890'];

        // Only the administrator sees the tests.
        $this->agent(static::APP)->getJson('/api/shop')->assertJson(['ads' => ['is_enabled' => false, 'app' => null]]);
        Passport::actingAs($this->start($this->admin, 3000)->fresh());
        $this->getJson('/api/shop')->assertJson(['ads' => ['is_enabled' => true, 'has_google' => true, 'app' => ['is_test' => true]]]);

        Passport::actingAs($this->player->fresh());
        config(['game.ads.app_is_test' => false]);
        $this->getJson('/api/shop')->assertJson(['ads' => ['app' => null]]);
        $this->get('/app-ads.txt')->assertNotFound();

        config(['game.ads.app_id' => $real['app'], 'game.ads.app_unit' => $real['unit']]);
        $this->getJson('/api/shop')->assertJson(['ads' => ['app' => $real + ['is_test' => false]]]);
        $token = $this->postJson('/api/shop/ad')->assertOk()->json('token');
        $this->travel(20)->seconds();
        $this->postJson("/api/shop/ad/{$token}")->assertOk()->assertJson(['solarion' => 3]);
        $this->assertSame(1, AdView::whereNotNull('rewarded_at')->count());

        $this->get('/app-ads.txt')->assertOk()->assertSee('google.com, pub-1234567890123456, DIRECT, f08c47fec0942fa0');
        $this->agent('Mozilla/5.0')->getJson('/api/shop')->assertJson(['ads' => ['app' => null, 'is_enabled' => false]]);
    }

    public function testPlayGames()
    {
        $this->getJson('/api/play-games')->assertNotFound();

        config(['game.play.games_ids' => '<resources><string name="app_id" translatable="false">123456789012</string>'
            .'<string name="achievement_settler" translatable="false">CgkIsettler01</string>'
            .'<string name="achievement_governor" translatable="false">CgkIgovernor1</string>'
            .'<string name="achievement_battletested" translatable="false">CgkIbattle001</string>'
            .'<string name="leaderboard_experience" translatable="false">CgkIscore0001</string></resources>']);

        $this->player->fresh()->update(['experience' => 1234]);
        UserAchievement::create(['user_id' => $this->player->id, 'type' => 'planet', 'tier' => 2]);
        UserAchievement::create(['user_id' => $this->player->id, 'type' => 'battle', 'tier' => 1]);
        UserAchievement::create(['user_id' => $this->player->id, 'type' => 'trade', 'tier' => 1]);
        Passport::actingAs($this->player->fresh());

        $data = $this->getJson('/api/play-games')->assertOk()->json();
        $this->assertEqualsCanonicalizing(['CgkIsettler01', 'CgkIgovernor1', 'CgkIbattle001'], $data['achievements']);
        $this->assertSame(['CgkIscore0001' => 1234], $data['scores']);
    }

    public function testSettings()
    {
        $file = tempnam(sys_get_temp_dir(), 'config');
        config(['game.config_file' => $file]);

        $code = 200;
        Http::fake([GooglePlay::TOKEN_URL => function () use (&$code) {
            return Http::response(['access_token' => 'token', 'expires_in' => 3600], $code);
        }]);

        $this->actingAs($this->admin)->get('/admin/einstellungen')->assertOk()->assertSee('solarion_treasure')->assertDontSee('spiel@example.iam');

        $name = SettingController::inputName('game.play.service_account');
        $save = fn ($json) => $this->post('/admin/einstellungen/googleplay', [$name => $json]);

        $save('{"private_key": "x"}')->assertSessionHasErrors($name);
        $code = 401;
        $save($this->account())->assertSessionHasErrors($name);
        $code = 200;
        $save($this->account())->assertSessionHasNoErrors();
        $this->assertStringContainsString('game.play.service_account', file_get_contents($file));
        $this->assertStringNotContainsString('PRIVATE', file_get_contents($file));
        unlink($file);
    }
}
