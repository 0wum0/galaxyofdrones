<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\SettingsTableSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class LegalTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SettingsTableSeeder::class);
    }

    public function testIsHiddenWithoutDetails()
    {
        foreach (['imprint', 'privacy', 'deletion'] as $name) {
            $this->get(route($name))->assertNotFound();
        }

        $this->get(route('register'))->assertOk()->assertDontSee(route('imprint'));

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('imprint'))->assertOk()->assertSee(trans('messages.legal.incomplete'));
    }

    public function testIsShown()
    {
        config(['game.legal' => [
            'name' => 'Erika <b>Muster</b>', 'street' => 'Weg 1', 'city' => '12345 Ort', 'country' => 'Deutschland',
            'email' => 'post@example.com', 'phone' => null, 'imprint_text' => "Zeile\nzwei", 'privacy_text' => null,
        ], 'game.story.is_enabled' => true, 'game.story.groq_key' => 'gsk-test-key']);

        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);

            // Google wants the page without a login and with the name of the app.
            $this->get(route('deletion'))->assertOk()->assertSee('Galaxy of Drones')->assertSee('post@example.com')->assertSee(route('login'));

            foreach (['imprint', 'privacy'] as $name) {
                $this->get(route($name))->assertOk()
                    ->assertSee('Erika <b>Muster</b>')
                    ->assertSee('post@example.com')
                    ->assertDontSee('gsk-test-key');
            }

            $this->get(route('privacy'))->assertSee('Groq')->assertDontSee('Cloudflare')
                ->assertSee('Google Ireland')->assertSee('id="werbung"', false)->assertSee('<ad-consent', false)->assertSee('id="anticheat"', false);
        }

        $this->get(route('register'))->assertSee(route('privacy'))->assertSee(route('terms'));
    }

    public function testAddressOfTheGameIsUsed()
    {
        config(['mail.from.address' => 'spiel@example.com', 'game.legal' => [
            'name' => 'Erika', 'street' => 'Weg 1', 'city' => '12345 Ort', 'country' => 'Deutschland',
            'email' => '', 'phone' => null, 'imprint_text' => null, 'privacy_text' => null,
        ]]);

        $this->get(route('privacy'))->assertOk()->assertSee('spiel@example.com');
    }

    public function testNothingIsLoadedFromOthers()
    {
        foreach (['app', 'admin'] as $name) {
            $this->assertDoesNotMatchRegularExpression('/(url\(|@import)\s*[\'"]?(https?:)?\/\//', file_get_contents(public_path("css/{$name}.css")));
        }
    }
}
