<?php

namespace Tests\Feature\Api;

use App\Game\ConstructionManager;
use App\Game\DiscordManager;
use App\Game\PushManager;
use App\Models\Construction;
use App\Models\Message;
use App\Models\PushMessage;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Support\WebPush;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class PushTest extends AdminTestCase
{
    const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/device-';

    /**
     * The example of RFC 8291.
     */
    const PUBLIC_KEY = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';

    const AUTH_TOKEN = 'BTBZMqHH6r4Tts7J_aSIgg';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('app.default_locale', 'de');
        app()->setLocale('de');
        Passport::actingAs($this->player);
        $this->actingAs($this->player, 'web');
    }

    protected function device($id = 1, array $types = ['attack', 'build'], array $values = [])
    {
        return $values + [
            'endpoint' => static::ENDPOINT.$id, 'public_key' => static::PUBLIC_KEY,
            'auth_token' => static::AUTH_TOKEN, 'types' => $types,
        ];
    }

    public function testEncryption()
    {
        $public = WebPush::decode('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
        $der = hex2bin('30770201010420').WebPush::decode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw')
            .hex2bin('a00a06082a8648ce3d030107a144034200').$public;

        $this->assertSame(
            'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN',
            WebPush::encode(app(WebPush::class)->encrypt(
                'When I grow up, I want to be a watermelon',
                WebPush::decode(static::PUBLIC_KEY),
                WebPush::decode(static::AUTH_TOKEN),
                "-----BEGIN EC PRIVATE KEY-----\n".base64_encode($der)."\n-----END EC PRIVATE KEY-----",
                WebPush::decode('DGv6ra1nlYgDCS1FRnbzlw')
            ))
        );

        // This is not a point of the curve.
        $this->assertNull(app(WebPush::class)->encrypt('x', "\x04".str_repeat('a', 64), str_repeat('a', 16)));
    }

    public function testRequest()
    {
        Http::fake(['*' => Http::response('', 201)]);
        $webPush = new WebPush();

        foreach (range(1, 20) as $i) {
            $this->assertSame(201, $webPush->send(static::ENDPOINT.$i, static::PUBLIC_KEY, static::AUTH_TOKEN, 'x', true, 60, 'galaxy-attack'));
        }

        // The signature is right and the keys are the same for every request.
        $key = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".base64_encode(
            hex2bin(WebPush::PUBLIC_PREFIX).WebPush::decode((new WebPush())->publicKey())
        )."\n-----END PUBLIC KEY-----");

        foreach (Http::recorded() as [$request]) {
            $this->assertSame(1, preg_match('/^vapid t=(([^.]+)\.([^.]+))\.([^,]+), k=(.+)$/', $request->header('Authorization')[0], $match));
            $this->assertSame($webPush->publicKey(), $match[5]);
            $claims = json_decode(WebPush::decode($match[3]), true);
            $this->assertSame('https://fcm.googleapis.com', $claims['aud']);
            $this->assertSame(['high', '60', 'galaxy-attack', 'aes128gcm'], [
                $request->header('Urgency')[0], $request->header('TTL')[0], $request->header('Topic')[0], $request->header('Content-Encoding')[0],
            ]);

            $raw = WebPush::decode($match[4]);
            $this->assertSame(64, strlen($raw));
            $number = function ($value) {
                $value = ltrim($value, "\0");
                $value = ord($value[0]) > 127 ? "\0{$value}" : $value;

                return "\x02".chr(strlen($value)).$value;
            };
            $der = $number(substr($raw, 0, 32)).$number(substr($raw, 32));
            $this->assertSame(1, openssl_verify($match[1], "\x30".chr(strlen($der)).$der, $key, OPENSSL_ALGO_SHA256));
        }

        $this->assertStringNotContainsString('PRIVATE KEY', file_get_contents(config('game.push.key_file')));

        // No other server is called.
        foreach (['http://fcm.googleapis.com/x', 'https://localhost/x', 'https://fcm.googleapis.com.evil.com/x', 'https://evil.com/fcm.googleapis.com/x', 'https://a@evil.com/x', 'https://notify.windows.com:22/x'] as $url) {
            $this->assertSame(410, $webPush->send($url, static::PUBLIC_KEY, static::AUTH_TOKEN, 'x'));
        }

        foreach (['https://web.push.apple.com/a', 'https://updates.push.services.mozilla.com/wpush/v2/a', 'https://wns2-par02p.notify.windows.com/w/?token=a%2b'] as $url) {
            $this->assertSame(201, $webPush->send($url, static::PUBLIC_KEY, static::AUTH_TOKEN, 'x'));
        }
    }

    public function testDevices()
    {
        foreach ([['endpoint' => 'https://10.0.0.1/x'], ['public_key' => 'x'], ['auth_token' => 'x'], ['types' => ['x']], ['types' => null]] as $values) {
            $this->putJson('/api/push', $this->device(1, ['attack'], $values))->assertStatus(422);
        }

        // Some versions of Chrome have this address.
        $this->putJson('/api/push', $this->device(1, ['attack'], ['endpoint' => 'https://jmt17.google.com/fcm/send/x']))->assertNoContent();
        PushSubscription::query()->delete();

        $this->putJson('/api/push', $this->device())->assertNoContent();
        $this->putJson('/api/push', $this->device(1, ['battle']))->assertNoContent();
        $this->assertSame(['battle'], PushSubscription::sole()->types);

        // Another player logs in on the same device.
        $other = $this->start(User::factory()->create(), 100);
        Passport::actingAs($other);
        $this->deleteJson('/api/push', ['endpoint' => static::ENDPOINT.'1'])->assertNoContent();
        $this->postJson('/api/push/test', ['endpoint' => static::ENDPOINT.'1'])->assertNotFound();
        $this->assertSame(1, PushSubscription::count());
        $this->putJson('/api/push', $this->device())->assertNoContent();
        $this->assertSame($other->id, PushSubscription::sole()->user_id);

        Http::fake(['*' => Http::sequence()->push('', 201)->push('', 500)->push('', 410)]);
        $this->postJson('/api/push/test', ['endpoint' => static::ENDPOINT.'1'])->assertOk()->assertExactJson(['is_sent' => true, 'status' => 201]);
        $this->postJson('/api/push/test', ['endpoint' => static::ENDPOINT.'1'])->assertExactJson(['is_sent' => false, 'status' => 500]);
        $this->assertSame(1, PushSubscription::count());
        $this->postJson('/api/push/test', ['endpoint' => static::ENDPOINT.'1'])->assertExactJson(['is_sent' => false, 'status' => 410]);
        $this->assertSame(0, PushSubscription::count());

        foreach (range(1, 12) as $id) {
            $this->putJson('/api/push', $this->device($id))->assertNoContent();
        }

        $this->assertSame(PushManager::MAX_DEVICES, PushSubscription::count());
        $this->assertTrue(PushSubscription::where('endpoint', static::ENDPOINT.'12')->exists());
        $this->assertFalse(PushSubscription::where('endpoint', static::ENDPOINT.'1')->exists());

        $this->deleteJson('/api/push', ['endpoint' => static::ENDPOINT.'12'])->assertNoContent();
        $this->assertFalse(PushSubscription::where('endpoint', static::ENDPOINT.'12')->exists());

        config(['game.push.is_enabled' => false]);
        $this->putJson('/api/push', $this->device())->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('window.PUSH', false);
    }

    public function testMessages()
    {
        $payloads = [];
        $status = 201;
        $this->mock(WebPush::class)->shouldReceive('publicKey')->andReturn('x')->getMock()->shouldReceive('send')->andReturnUsing(function ($endpoint, $key, $auth, $payload, $isUrgent) use (&$payloads, &$status) {
            $payloads[] = json_decode($payload, true) + ['endpoint' => $endpoint, 'urgent' => $isUrgent];

            return is_array($status) ? $status[$endpoint] : $status;
        });

        $manager = app(PushManager::class);
        $manager->subscribe($this->player, static::ENDPOINT.'1', 'x', 'x', ['attack', 'build']);
        $manager->subscribe($this->player, static::ENDPOINT.'2', 'x', 'x', ['build']);

        // The warning is the first one and the buildings are only one message.
        $manager->notify($this->player, 'build', 'Mine', 'Alpha');
        $manager->notify($this->player, 'build', 'Werft', 'Alpha');
        $manager->notify($this->player, 'research', 'Laser');
        app(DiscordManager::class)->notify($this->player, 'attack', 'Angriff', 'Bald');
        $manager->notify(User::factory()->create(['is_bot' => true]), 'attack', 'x');
        $manager->notify(null, 'attack', 'x');
        $this->assertSame(4, PushMessage::count());

        $this->artisan('push:run')->assertExitCode(0);
        $this->assertSame(0, PushMessage::count());
        $this->assertSame(['Angriff', '2 Aufträge fertig', '2 Aufträge fertig'], array_column($payloads, 'title'));
        $this->assertSame([true, false, false], array_column($payloads, 'urgent'));
        $this->assertSame("Werft\nMine", $payloads[1]['text']);
        $this->assertSame('galaxy-attack', $payloads[0]['tag']);

        // Without internet it is tried again, but not forever.
        $status = 0;
        $manager->notify($this->player, 'attack', 'x');
        $manager->run();
        $manager->run();
        $this->assertSame(2, PushMessage::sole()->attempts);
        $manager->run();
        $this->assertSame(0, PushMessage::count());
        $this->assertSame(0, (int) PushSubscription::sum('failures'));

        // One device does not exist anymore, the other one is broken.
        $status = [static::ENDPOINT.'1' => 410, static::ENDPOINT.'2' => 403];
        $manager->notify($this->player, 'build', 'x');
        $manager->run();
        $this->assertSame(0, PushMessage::count());
        $this->assertSame(1, PushSubscription::sole()->failures);
        PushSubscription::query()->update(['failures' => 9]);
        $manager->notify($this->player, 'build', 'x');
        $manager->run();
        $this->assertSame(0, PushSubscription::count());

        // Old warnings are not sent.
        $status = 201;
        $payloads = [];
        $manager->subscribe($this->player, static::ENDPOINT.'1', 'x', 'x', ['attack', 'build']);
        $manager->notify($this->player, 'attack', 'x');
        $manager->notify($this->player, 'build', 'x');
        Carbon::setTestNow(Carbon::now()->addHours(3));
        $manager->run();
        $this->assertSame(['x'], array_column($payloads, 'title'));
        $this->assertSame('galaxy-build', $payloads[0]['tag']);

        // Who is locked does not get anything.
        $this->player->update(['is_enabled' => false]);
        $manager->notify($this->player, 'build', 'x');
        $manager->run();
        $this->assertCount(1, $payloads);

        config(['game.push.is_enabled' => false]);
        $manager->notify($this->player, 'build', 'x');
        $this->assertSame(0, PushMessage::count());
    }

    public function testNotifications()
    {
        $other = $this->start(User::factory()->create(['username' => 'nachbar']), 100);
        $message = Message::create(['sender_id' => $other->id, 'recipient_id' => $this->player->id, 'message' => 'geheim']);
        $this->player->notify(new MessageSended($message->id));
        $push = PushMessage::sole();
        $this->assertSame(['message', 'Neue Nachricht von nachbar', ''], [$push->type, $push->title, $push->text]);

        // The own copy and the reports of the game do not ring.
        $other->notify(new MessageSended($message->id, false));
        $report = Message::create(['recipient_id' => $this->player->id, 'message' => 'Bericht']);
        $this->player->notify(new MessageSended($report->id, false));
        $this->assertSame(1, PushMessage::count());
        $this->player->notify(new MessageSended($report->id));
        $this->assertSame(2, PushMessage::count());

        PushMessage::query()->delete();
        $grid = $this->player->capital->grids()->whereNull('building_id')->first();
        $construction = Construction::factory()->create(['grid_id' => $grid->id, 'building_id' => 1, 'level' => 1]);
        app(ConstructionManager::class)->finish($construction);
        $this->assertSame('build', PushMessage::sole()->type);
        $this->assertStringContainsString('Stufe 1', PushMessage::sole()->title);

        PushSubscription::create(['user_id' => $other->id, 'hash' => 'x', 'endpoint' => 'x', 'public_key' => 'x', 'auth_token' => 'x', 'types' => ['offer']]);
        $this->assertSame([$other->id], app(PushManager::class)->wantedBy('offer'));
        $this->assertSame([], app(PushManager::class)->wantedBy('attack'));
    }

    public function testApp()
    {
        $manifest = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();
        $this->assertSame('standalone', $manifest['display']);
        $this->assertLessThanOrEqual(12, mb_strlen($manifest['short_name']));

        foreach ($manifest['icons'] as $icon) {
            $file = public_path(ltrim(parse_url($icon['src'], PHP_URL_PATH), '/'));
            $this->assertSame($icon['sizes'], implode('x', array_slice(getimagesize($file), 0, 2)));
        }

        foreach (PushManager::TYPES as $type => [$image]) {
            $this->assertFileExists(public_path("images/art/{$image}.jpg"));
            $this->assertNotSame("messages.push.many.{$type}", trans("messages.push.many.{$type}"));
            $this->assertNotSame("messages.push.types.{$type}", trans("messages.push.types.{$type}"));
        }

        $this->assertFileEquals(resource_path('js/sw.js'), public_path('sw.js'));
        $this->get('/')->assertOk()->assertSee('window.PUSH', false)->assertSee('manifest.webmanifest');

        // The game also works without a key.
        config(['game.push.key_file' => '/missing/push-keys.json']);
        app()->forgetInstance(WebPush::class);
        $this->get('/')->assertOk()->assertDontSee('window.PUSH', false)->assertDontSee('push-setting');
        auth('web')->logout();
        $this->get('/login')->assertOk()->assertSee('id="install-app"', false);
        $this->withHeader('Accept-Language', 'de')->get('/offline')->assertOk()->assertSee('Keine Verbindung');
    }
}
