<?php

namespace Tests\Feature\Web;

use App\Game\AdManager;
use App\Models\Planet;
use App\Models\Setting;
use App\Models\Star;
use App\Models\User;
use App\Support\AndroidApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AndroidTest extends TestCase
{
    use RefreshDatabase;

    const AGENT = 'Mozilla/5.0 (Linux; Android 16; wv) Chrome/140 Mobile GalaxyOfDronesApp/3';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['title', 'description', 'author'] as $key) {
            Setting::updateOrCreate(['key' => $key], ['value' => ['en' => 'Drones']]);
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path('framework/testing/android'));

        parent::tearDown();
    }

    protected function release($version = 3)
    {
        $folder = storage_path('framework/testing/android');
        File::ensureDirectoryExists($folder);
        File::put("{$folder}/game.apk", str_repeat('x', 3 * 1048576));
        File::put("{$folder}/android.json", json_encode([
            'file' => 'game.apk', 'version_code' => $version, 'version_name' => '1.2.3', 'sha256' => str_repeat('ab', 32),
        ]));
        config(['game.android.folder' => $folder]);
    }

    public function testDetection()
    {
        $this->assertFalse(AndroidApp::isRequest());

        request()->headers->set('User-Agent', static::AGENT);
        $this->assertSame(3, AndroidApp::version());
        $this->assertFalse(AndroidApp::isOutdated());

        $this->release(4);
        $this->assertTrue(AndroidApp::isOutdated());

        // Google does not allow its ads in an app.
        config(['game.ads.is_enabled' => true, 'game.ads.client' => 'ca-pub-1234567890']);
        $this->assertFalse(AdManager::isGoogleEnabled());
    }

    public function testGalaxy()
    {
        $user = User::factory()->create(['started_at' => now()]);
        $this->actingAs($user)->get('/')->assertOk()->assertDontSee('window.GALAXY', false)->assertSee('id="install-app"', false);

        $this->withHeader('User-Agent', static::AGENT)->get('/')->assertOk()
            ->assertSee('window.GALAXY', false)->assertSee('js/galaxy.js')->assertDontSee('id="install-app"', false);

        $images = AndroidApp::galaxy()['images'];
        $this->assertCount(18, $images);
    }

    public function testObjects()
    {
        $star = Star::factory()->create(['x' => 60000, 'y' => 50000]);
        $planet = Planet::factory()->create(['x' => 65000, 'y' => 1200, 'size' => Planet::SIZE_LARGE]);

        $data = array_chunk(array_values(unpack('V*', AndroidApp::objects())), 3);
        $this->assertContains([60000, 50000, $star->id], $data);

        $item = collect($data)->first(fn ($item) => $item[2] === $planet->id && $item[1] === 1200);
        $this->assertSame(65000, $item[0] & 0xFFFFF);
        $this->assertSame(min(7, $planet->resource_id), $item[0] >> 20 & 15);
        $this->assertSame((int) $planet->size, $item[0] >> 24 & 15);

        $this->getJson('/api/starmap/objects')->assertUnauthorized();
    }

    public function testFiles()
    {
        $response = $this->get('/android/files.json')->assertOk();
        $files = $response->json();

        $this->assertSame(md5_file(public_path('js/app.js')), $files['js/app.js']);
        $this->assertArrayHasKey('images/art/android.jpg', $files);
        $this->assertArrayHasKey('images/galaxy/planet-1.webp', $files);

        foreach (array_keys($files) as $file) {
            $this->assertDoesNotMatchRegularExpression('~\.(php|env|jks)$|^images/mail|admin\.(js|css)$~', $file);
        }

        // The app does not load the list again if nothing has changed.
        $this->withHeader('If-None-Match', $response->headers->get('ETag'))->get('/android/files.json')->assertStatus(304);
    }

    public function testPage()
    {
        $admin = User::factory()->create(['id' => 1, 'started_at' => now()]);
        $user = User::factory()->create(['started_at' => now()]);

        $this->actingAs($admin)->get('/android')->assertNotFound();
        $this->release();

        // The first player can look at it before the others.
        $this->actingAs($admin)->get('/android')->assertOk()->assertSee('download/game.apk')
            ->assertSee('1.2.3')->assertSee(str_repeat('ab', 32))->assertSee(__('messages.android.hidden'))
            ->assertDontSee('id="install-app"', false);
        $this->actingAs($user)->get('/android')->assertNotFound();

        config(['game.android.is_enabled' => true]);
        $this->actingAs($user)->get('/android')->assertOk()->assertDontSee(__('messages.android.hidden'));
        $this->get('/')->assertOk()->assertSee('data-android="'.route('android').'"', false);

        // Only an old app gets the hint for the update.
        $this->withHeader('User-Agent', static::AGENT)->get('/')->assertDontSee('id="install-app"', false);
        $this->release(4);
        $this->get('/')->assertSee(__('messages.android.update_text'));

        // Google Play updates its apps itself.
        $this->withHeader('User-Agent', static::AGENT.' GooglePlay')->get('/')->assertDontSee(__('messages.android.update_text'));
    }

    public function testLinks()
    {
        config(['game.android.fingerprint' => '']);
        $this->get('/.well-known/assetlinks.json')->assertNotFound();

        config(['game.android.fingerprint' => implode(':', array_fill(0, 32, 'AB'))]);
        $this->get('/.well-known/assetlinks.json')->assertOk()->assertJsonPath('0.target.package_name', 'eu.galaxyofdrones.app');

        config(['game.play.fingerprint' => $play = implode(':', array_fill(0, 32, 'CD'))]);
        $this->get('/.well-known/assetlinks.json')->assertJsonPath('0.target.sha256_cert_fingerprints.1', $play);
    }
}
