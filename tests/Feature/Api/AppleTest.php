<?php

namespace Tests\Feature\Api;

use App\Game\PushManager;
use App\Http\Controllers\Admin\SettingController;
use App\Models\Message;
use App\Models\Purchase;
use App\Models\PushSubscription;
use App\Models\UserAchievement;
use App\Support\AppleApp;
use App\Support\ApplePush;
use App\Support\Payments\AppStore;
use App\Support\WebPush;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class AppleTest extends AdminTestCase
{
    const APP = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_7 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Safari/604.1 GalaxyOfDronesApp/2 AppStore';

    const ADDRESS = 'https://api.push.apple.com/3/device/';

    protected static $chain;

    protected static $key;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::preventStrayRequests();
        $this->freezeSecond();
        static::$chain ??= $this->chain();

        config([
            'mail.default' => 'array',
            'game.legal' => ['name' => 'Erika Muster', 'street' => 'Weg 1', 'city' => '12345 Ort', 'country' => 'Deutschland',
                'email' => 'post@example.com', 'phone' => null, 'imprint_text' => null, 'privacy_text' => null],
            'game.shop.is_enabled' => true, 'game.shop.tax' => 'small',
            'game.shop.stripe_secret' => 'sk_live_geheim', 'game.shop.stripe_webhook_secret' => 'whsec_geheim',
            'game.apple.team' => 'ABCDE12345',
        ]);

        // Only Apple can sign with its own root.
        $root = openssl_x509_fingerprint(static::$chain[2], 'sha256');
        $this->app->bind(AppStore::class, fn () => new class($root) extends AppStore
        {
            public function __construct(protected $fingerprint)
            {
            }

            protected function root()
            {
                return $this->fingerprint;
            }
        });

        $this->player->update(['solarion' => 2]);
        Passport::actingAs($this->player->fresh());
        $this->withHeader('User-Agent', static::APP);
    }

    /**
     * Create certificates like the ones of Apple.
     */
    protected function chain($marks = [AppStore::ISSUER_MARK, AppStore::LEAF_MARK])
    {
        $file = tempnam(sys_get_temp_dir(), 'apple');
        file_put_contents($file, "[req]\ndistinguished_name=dn\n[dn]\n[root]\nbasicConstraints=critical,CA:TRUE\n"
            ."[issuer]\nbasicConstraints=critical,CA:TRUE\n{$marks[0]}=ASN1:NULL\n[leaf]\n{$marks[1]}=ASN1:NULL\n");

        $create = function ($name, $issuer, $issuerKey) use ($file) {
            $options = ['config' => $file, 'digest_alg' => 'sha256', 'x509_extensions' => $name];
            $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
            $request = openssl_csr_new(['commonName' => $name], $key, $options);
            openssl_x509_export(openssl_csr_sign($request, $issuer, $issuerKey ?: $key, 30, $options, random_int(1, 1000000)), $text);

            return [$text, $key];
        };

        [$root, $rootKey] = $create('root', null, null);
        [$issuer, $issuerKey] = $create('issuer', $root, $rootKey);
        [$leaf, static::$key] = $create('leaf', $issuer, $issuerKey);
        unlink($file);

        return [$leaf, $issuer, $root];
    }

    protected function sign(array $data, $chain = null, $key = null)
    {
        $x5c = array_map(fn ($text) => preg_replace('/-----[^-]+-----|\s/', '', $text), $chain ?: static::$chain);
        $text = WebPush::encode(json_encode(['alg' => 'ES256', 'x5c' => $x5c])).'.'
            .WebPush::encode(json_encode($data + ['signedDate' => (time() + 5) * 1000]));
        openssl_sign($text, $signature, $key ?: static::$key, OPENSSL_ALGO_SHA256);

        return $text.'.'.WebPush::encode(WebPush::rawSignature($signature));
    }

    protected function solarion()
    {
        return (int) $this->player->fresh()->solarion;
    }

    public function testProviders()
    {
        $this->getJson('/api/shop')->assertJson(['providers' => ['apple'], 'packs' => [2 => ['product' => 'solarion_crate']]])
            ->assertJsonCount(1, 'providers');
        $this->postJson('/api/shop', ['pack' => 'crate', 'provider' => 'stripe', 'consent' => true])->assertNotFound();

        $this->withHeader('User-Agent', 'Safari')->getJson('/api/shop')->assertJson(['providers' => ['stripe']])->assertJsonCount(1, 'providers');

        config(['game.apple.team' => '']);
        $this->withHeader('User-Agent', static::APP)->getJson('/api/shop')->assertJsonCount(0, 'providers');
        $this->postJson('/api/shop/apple', ['receipts' => ['x']])->assertNotFound();
        $this->postJson('/shop/meldung/apple', ['signedPayload' => 'x'])->assertNotFound();
        $this->get('/.well-known/apple-app-site-association')->assertNotFound();
    }

    public function testPurchase()
    {
        $data = $this->postJson('/api/shop', ['pack' => 'crate', 'provider' => 'apple', 'consent' => true])->assertOk()->json();
        $purchase = Purchase::sole();
        $this->assertSame(['solarion_crate', $purchase->token], [$data['product'], $data['token']]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $data['token']);

        $transaction = [
            'transactionId' => '200000001', 'bundleId' => 'eu.galaxyofdrones.app', 'productId' => 'solarion_crate', 'quantity' => 1,
            'appAccountToken' => strtoupper($purchase->token), 'environment' => 'Production', 'type' => 'Consumable',
        ];
        $bring = fn ($receipts) => $this->postJson('/api/shop/apple', ['receipts' => $receipts])->assertOk()->json('delivered');
        $good = $this->sign($transaction);
        $strange = $this->chain(['1.2.3.4', '1.2.3.5']);
        [$header, , $signature] = explode('.', $good);

        // Nothing of it was signed by Apple, or it is for something else.
        $wrong = [
            'falsch', 'a.b.c',
            $header.'.'.WebPush::encode(json_encode($transaction)).'.'.$signature,
            $this->sign($transaction, $strange),
            $this->sign($transaction, null, openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'])),
            $this->sign($transaction + ['signedDate' => 1000]),
        ];
        static::$chain = $this->chain();
        $this->assertSame([], $bring($wrong));
        // This chain has another root.
        $this->assertSame([], $bring([$this->sign($transaction)]));
    }

    public function testDelivery()
    {
        $token = $this->postJson('/api/shop', ['pack' => 'crate', 'provider' => 'apple', 'consent' => true])->json('token');
        $transaction = [
            'transactionId' => '200000001', 'bundleId' => 'eu.galaxyofdrones.app', 'productId' => 'solarion_crate', 'quantity' => 1,
            'appAccountToken' => $token, 'environment' => 'Production',
        ];
        $bring = fn (...$receipts) => $this->postJson('/api/shop/apple', ['receipts' => $receipts])->assertOk()->json('delivered');

        $this->assertSame([], $bring(
            $this->sign(['bundleId' => 'com.example.app'] + $transaction),
            $this->sign(['productId' => 'solarion_treasure'] + $transaction),
            $this->sign(['revocationDate' => 1] + $transaction),
            $this->sign(['environment' => 'Xcode'] + $transaction),
            $this->sign(['appAccountToken' => '00000000-0000-0000-0000-000000000000'] + $transaction)
        ));
        config(['game.apple.is_sandbox' => false]);
        $this->assertSame([], $bring($this->sign(['environment' => 'Sandbox'] + $transaction)));
        $this->assertSame(2, $this->solarion());

        // Only once, but the app may ask again.
        $this->assertSame([1], $bring('falsch', $this->sign($transaction)));
        $this->assertSame([0], $bring($this->sign($transaction)));
        $this->assertSame(64, $this->solarion());
        $this->assertStringContainsString('Apple', Message::latest('id')->first()->message);

        // The money goes back.
        $notify = fn ($type) => $this->postJson('/shop/meldung/apple', ['signedPayload' => $this->sign([
            'notificationType' => $type, 'data' => ['signedTransactionInfo' => $this->sign($transaction)],
        ])])->assertNoContent();
        $notify('TEST');
        $notify('ONE_TIME_CHARGE');
        $this->assertSame(64, $this->solarion());
        $notify('REFUND');
        $notify('REFUND');
        $this->assertSame(2, $this->solarion());
        $this->assertSame(Purchase::STATUS_REFUNDED, Purchase::sole()->status);
        $this->postJson('/shop/meldung/apple', ['signedPayload' => 'falsch'])->assertStatus(400);
    }

    public function testPush()
    {
        $address = static::ADDRESS.str_repeat('ab', 32);

        $this->putJson('/api/push', ['endpoint' => 'https://web.push.apple.com/x', 'types' => ['attack']])->assertStatus(422);
        $this->putJson('/api/push', ['endpoint' => $address, 'types' => ['attack']])->assertNoContent();
        $this->assertSame(1, PushSubscription::where('user_id', $this->player->id)->count());

        // Without the key the messages wait.
        app(PushManager::class)->notify($this->player->fresh(), 'attack', 'Angriff!', 'Rot');
        $this->assertSame(0, app(PushManager::class)->run());

        openssl_pkey_export(static::$key, $private);
        // The form has removed the line breaks.
        config(['game.apple.push_key_id' => 'KEY1234567', 'game.apple.push_key' => str_replace("\n", '', $private)]);
        Http::fake([static::ADDRESS.'*' => Http::sequence()->push('')->push(['reason' => 'InvalidProviderToken'], 403)->push(['reason' => 'BadDeviceToken'], 400)]);
        $this->assertSame(1, app(PushManager::class)->run());
        Http::assertSent(function (Request $request) use ($address) {
            [$header, $data] = array_map(fn ($part) => json_decode(WebPush::decode($part), true), explode('.', substr($request->header('Authorization')[0], 7)));

            return $request->url() === $address && $header['kid'] === 'KEY1234567' && $data['iss'] === 'ABCDE12345'
                && $request->header('apns-topic') === ['eu.galaxyofdrones.app'] && $request->header('apns-priority') === ['10']
                && $request['aps']['alert'] === ['title' => 'Angriff!', 'body' => 'Rot'] && str_starts_with($request['image'], 'http');
        });

        $this->postJson('/api/push/test', ['endpoint' => $address])->assertJson(['is_sent' => false, 'status' => 503]);
        $this->postJson('/api/push/test', ['endpoint' => $address])->assertJson(['is_sent' => false, 'status' => 410]);
        $this->assertSame(0, PushSubscription::count());
    }

    public function testGameCenterAndAds()
    {
        UserAchievement::create(['user_id' => $this->player->id, 'type' => 'planet', 'tier' => 2]);

        $this->getJson('/api/play-games')->assertOk()->assertJson(['achievements' => ['galaxy.planet.1', 'galaxy.planet.2']]);
        $this->withHeader('User-Agent', 'Safari')->getJson('/api/play-games')->assertNotFound();
        $this->withHeader('User-Agent', static::APP);

        $this->getJson('/api/shop')->assertJson(['ads' => ['app' => null]]);
        config(['game.ads.ios_is_test' => false, 'game.ads.ios_id' => 'ca-app-pub-1234567890123456~1234567890', 'game.ads.ios_unit' => 'ca-app-pub-1234567890123456/1234567890']);
        $this->getJson('/api/shop')->assertJson(['ads' => ['app' => ['unit' => 'ca-app-pub-1234567890123456/1234567890', 'is_test' => false]]]);
        $this->get('/app-ads.txt')->assertSee('pub-1234567890123456');
    }

    public function testFilesOfTheApp()
    {
        config(['app.url' => 'https://spiel.example']);

        foreach ([
            '<img src="/images/a.png?id=1">' => '<img src="galaxy://site/images/a.png?id=1">',
            "url('https://spiel.example/images/a.jpg')" => "url('galaxy://site/images/a.jpg')",
            '{"image":"https:\/\/spiel.example\/images\/a.jpg"}' => '{"image":"galaxy:\/\/site\/images\/a.jpg"}',
            ':x="{&quot;a&quot;:&quot;\/images\/a.jpg&quot;}"' => ':x="{&quot;a&quot;:&quot;galaxy:\/\/site\/images\/a.jpg&quot;}"',
            "JSON.parse('\\u0022https:\\\\\\/\\\\\\/spiel.example\\\\\\/images\\\\\\/a.jpg\\u0022')" => "JSON.parse('\\u0022galaxy:\\\\\\/\\\\\\/site\\\\\\/images\\\\\\/a.jpg\\u0022')",
            '<starmap image-path="/images">' => '<starmap image-path="galaxy://site/images">',
            '<a href="https://spiel.example/bericht/images/1">' => '<a href="https://spiel.example/bericht/images/1">',
            '<img src="https://example.com/images/a.png">' => '<img src="https://example.com/images/a.png">',
        ] as $text => $result) {
            $this->assertSame($result, AppleApp::useFiles($text));
        }

        $this->app['auth']->forgetGuards();
        config(['app.url' => 'http://localhost']);
        $page = $this->get('/login')->assertOk()->getContent();
        $this->assertStringContainsString('src="/js/app.js', $page);
        $this->assertDoesNotMatchRegularExpression('~["\'(](http://localhost)?/(images|videos|css)/~', $page);
        $this->assertStringContainsString('href="/apple/app.css', $page);
        $styles = $this->get('/apple/app.css?id=1')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8')->getContent();
        $this->assertStringContainsString('galaxy://site/images/', $styles);
        $this->assertStringNotContainsString('../images/', $styles);
        $this->assertStringContainsString('../fonts/', $styles);
        $this->assertStringContainsString('href="/css/app.css', $this->withHeader('User-Agent', 'Safari')->get('/login')->getContent());
    }

    public function testSettings()
    {
        $file = tempnam(sys_get_temp_dir(), 'config');
        config(['game.config_file' => $file]);
        openssl_pkey_export(static::$key, $private);
        $data = ['game__apple__team' => 'ABCDE12345', 'game__apple__push_key_id' => 'KEY1234567', 'game__apple__is_sandbox' => 1];

        Http::fake([static::ADDRESS.'*' => Http::sequence()->push(['reason' => 'InvalidProviderToken'], 403)->push(['reason' => 'BadDeviceToken'], 400)]);
        $this->actingAs($this->admin->fresh())->get(route('admin_settings'))->assertOk()->assertSee('solarion_crate')->assertSee('/shop/meldung/apple');
        $url = action([SettingController::class, 'update'], 'appstore');
        $this->post($url, $data + ['game__apple__push_key' => $private])->assertSessionHasErrors('game__apple__push_key');
        $this->post($url, $data + ['game__apple__push_key' => $private])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('PRIVATE KEY', file_get_contents($file));
        unlink($file);

        $this->assertNull(AppleApp::url());
        config(['game.apple.app_id' => '1234567890']);
        $this->withHeader('User-Agent', 'Safari')->get('/login');
        $this->assertSame('https://apps.apple.com/app/id1234567890', AppleApp::url());
        $this->get('/.well-known/apple-app-site-association')->assertJson(['webcredentials' => ['apps' => ['ABCDE12345.eu.galaxyofdrones.app']]]);
        $this->assertFalse(ApplePush::isAddress('https://web.push.apple.com/abc'));
    }
}
