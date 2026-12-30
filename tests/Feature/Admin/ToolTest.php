<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\Admin\ToolController;
use App\Mail\Letter;
use App\Models\Message;
use App\Models\User;
use App\Support\GameConfig;
use Illuminate\Support\Facades\Mail;

class ToolTest extends AdminTestCase
{
    protected $file;

    protected function setUp(): void
    {
        parent::setUp();

        $this->file = tempnam(sys_get_temp_dir(), 'god');

        config()->set('game.config_file', $this->file);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        @unlink("{$this->file}.lock");

        parent::tearDown();
    }

    public function testTools()
    {
        $this->get('/admin/werkzeuge')->assertOk();

        foreach (array_keys(ToolController::TOOLS) as $tool) {
            $this->post("/admin/werkzeuge/{$tool}")->assertSessionHas('admin_success');
        }

        $this->post('/admin/werkzeuge/unbekannt')->assertNotFound();
        $this->assertSame(1, $this->player->missions()->count());

        $this->post('/admin/werkzeuge/nachricht', ['message' => 'An alle'])->assertSessionHas('admin_success');
        // The sender gets a copy, a new player can read it later and a bot never does.
        $this->assertSame([$this->admin->id, $this->player->id], Message::whereNull('mission_id')->orderBy('recipient_id')->pluck('recipient_id')->all());

        $new = User::factory()->create(['is_enabled' => true, 'started_at' => null]);
        User::factory()->create(['is_enabled' => true, 'is_bot' => true]);
        $this->post('/admin/werkzeuge/nachricht', ['message' => 'Noch einmal'])->assertSessionHas('admin_success', fn ($text) => str_contains($text, 'an 2 Spieler'));
        $this->assertSame(1, Message::where('recipient_id', $new->id)->count());

        User::whereKeyNot($this->admin->id)->update(['is_enabled' => false]);
        $this->get('/admin/werkzeuge')->assertSee('0 Spieler');
        $this->post('/admin/werkzeuge/nachricht', ['message' => 'Niemand da'])->assertSessionHas('admin_error');
        User::query()->update(['is_enabled' => true]);
        $new->delete();

        $solarion = $this->player->solarion;
        $this->post('/admin/werkzeuge/geschenk', ['solarion' => '3', 'energy' => ''])->assertSessionHas('admin_success');
        $this->assertSame($solarion + 3, $this->player->fresh()->solarion);
    }

    public function testSettings()
    {
        $this->get('/admin/einstellungen')->assertOk()->assertSee('Startenergie');
        $this->post('/admin/einstellungen/texte', ['title' => ['en' => 'New', 'de' => 'Neu']])->assertSessionHasNoErrors();
        $this->assertSame('Neu', setting('title', 'de') ?: setting('title'));

        $rate = $this->player->production_rate;
        $server = ['app__speed' => '2', 'app__sync_interval' => '5', 'auth__verify_email' => '0'];
        config()->set('mail.default', 'array');
        $this->post('/admin/einstellungen/server', ['auth__verify_email' => '1'] + $server)->assertSessionHasErrors('auth__verify_email');
        $this->post('/admin/einstellungen/server', $server)->assertSessionHasNoErrors();
        $this->assertEquals(2, config('app.speed'));
        $this->assertSame($rate * 2, $this->player->fresh()->production_rate);

        $mail = [
            'mail__default' => 'smtp', 'mail__from__address' => 'info@example.com', 'mail__from__name' => 'Spiel',
            'mail__mailers__smtp__host' => 'smtp.example.com', 'mail__mailers__smtp__port' => '465', 'mail__mailers__smtp__username' => 'info@example.com',
            'game__announcement__mail_minute' => '5', 'game__announcement__mail_day' => '100',
        ];
        config()->set('mail.mailers.smtp.password', null);
        $this->post('/admin/einstellungen/mail', $mail)->assertSessionHasErrors('mail__mailers__smtp__password');
        $this->post('/admin/einstellungen/mail', $mail + ['mail__mailers__smtp__password' => 'sehr-geheim'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('sehr-geheim', file_get_contents($this->file));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->file)), -4));
        $this->get('/admin/einstellungen')->assertDontSee('sehr-geheim');

        // An empty password keeps the saved one, also after a new request.
        $this->post('/admin/einstellungen/mail', $mail)->assertSessionHasNoErrors();
        config()->set('mail.mailers.smtp.password', null);
        GameConfig::apply();
        $this->assertSame('sehr-geheim', config('mail.mailers.smtp.password'));

        $rules = [];

        foreach (config('game') as $group => $values) {
            foreach (is_array($values) ? $values : [] as $name => $value) {
                $rules["game__{$group}__{$name}"] = (string) $value;
            }
        }

        $this->post('/admin/einstellungen/regeln', ['game__planet__settler_count' => '3'] + $rules)->assertSessionHasNoErrors();
        $this->assertSame(3, config('game.planet.settler_count'));

        // A switch which is off sends a zero.
        foreach (['shop__is_enabled', 'shop__paypal_is_test', 'ads__is_enabled', 'ads__is_test', 'speedup__is_enabled'] as $name) {
            $rules["game__{$name}"] = '1';
        }

        $shop = ['game__shop__tax' => 'vat', 'game__shop__stripe_secret' => 'sk_live_sehrgeheim'] + $rules;
        $this->post('/admin/einstellungen/shop', $shop)->assertSessionHasNoErrors();
        $this->assertSame('sk_live_sehrgeheim', config('game.shop.stripe_secret'));
        $this->assertStringNotContainsString('sehrgeheim', file_get_contents($this->file));
        $this->post('/admin/einstellungen/shop', ['game__shop__stripe_secret' => 'falsch'] + $shop)->assertSessionHasErrors('game__shop__stripe_secret');
        $this->post('/admin/einstellungen/werbung', ['game__ads__client' => 'ca-pub-1234567890123456'] + $rules)->assertSessionHasNoErrors();
        $this->post('/admin/einstellungen/werbung', ['game__ads__client' => 'falsch'] + $rules)->assertSessionHasErrors('game__ads__client');
        $this->post('/admin/einstellungen/ueberspringen', $rules)->assertSessionHasNoErrors();
        $this->post('/admin/einstellungen/regeln', ['game__mission__min_capacity' => '99'] + $rules)->assertSessionHasErrors('game__mission__min_capacity');
    }

    public function testTestMail()
    {
        config()->set('mail.default', 'array');
        $this->post('/admin/einstellungen/testmail', ['to' => 'a@example.com'])->assertSessionHas('admin_error');

        config()->set('mail.default', 'phpmail');
        Mail::fake();
        $this->post('/admin/einstellungen/testmail', ['to' => 'a@example.com'])->assertSessionHas('admin_success');
        Mail::assertSent(Letter::class, 1);
    }
}
