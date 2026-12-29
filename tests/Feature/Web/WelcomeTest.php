<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\GuideController;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WelcomeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['title' => 'Drones "&" Stars', 'description' => 'A game', 'author' => 'Koodilab'] as $key => $value) {
            Setting::updateOrCreate(['key' => $key], ['value' => ['en' => $value]]);
        }
    }

    public function testWelcome()
    {
        $response = $this->get('/')->assertOk()
            ->assertSee(route('register'))
            ->assertSee(__('welcome.headline'))
            ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
            ->assertSee('<meta name="description" content="'.e(__('welcome.description')).'">', false);

        foreach ($this->data($response) as $item) {
            $this->assertContains($item['@type'], ['VideoGame', 'FAQPage']);
        }

        // The game itself stays closed.
        $this->get('/starmap')->assertRedirect(route('login'));
        $this->getJson('/')->assertUnauthorized();
    }

    public function testGuide()
    {
        $areas = GuideController::areas();

        $this->assertCount(count(\App\Game\FaqManager::AREAS), $areas);
        $this->get('/hilfe')->assertOk()->assertSee($areas->first()['title']);
        $this->get('/hilfe/unbekannt')->assertNotFound();

        foreach ($areas as $slug => $area) {
            $this->assertMatchesRegularExpression('/^[a-z0-9-]+$/', $slug);

            $response = $this->get("/hilfe/{$slug}")->assertOk()->assertSee($area['title']);
            $this->assertCount(count($area['items']), $this->data($response)[0]['mainEntity']);
        }
    }

    public function testSitemap()
    {
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml');
        $urls = simplexml_load_string($response->getContent());

        $this->assertCount(GuideController::areas()->count() + 3, $urls->url);
        $this->get((string) $urls->url[4]->loc)->assertOk();
    }

    public function testGoogle()
    {
        $this->get('/login')->assertDontSee('google-site-verification');

        config(['game.seo.google' => 'abcdefghij_klmnop-1234567890']);
        $this->get('/')->assertSee('<meta name="google-site-verification" content="abcdefghij_klmnop-1234567890">', false);

        config(['game.seo.google' => '"><script>alert(1)</script>']);
        $this->get('/')->assertDontSee('alert(1)', false);
    }

    protected function data($response)
    {
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $response->getContent(), $match);

        return json_decode($match[1], true, 512, JSON_THROW_ON_ERROR)['@graph'];
    }
}
