<?php

namespace Tests\Feature\Admin;

use App\Game\AnnouncementManager;
use App\Models\Announcement;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

class AnnouncementTest extends AdminTestCase
{
    const URL = '/admin/werkzeuge/neuigkeiten';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function testPages()
    {
        $this->get(self::URL)->assertOk()->assertSee('Schreibe die erste');
        $this->get(self::URL.'/neu')->assertOk();

        $announcement = $this->save($this->data());

        $this->get(self::URL)->assertOk()->assertSee('Entwurf')->assertSee('Viel Neues');
        $this->get(self::URL."/{$announcement->id}")->assertOk()->assertSee('Erster')->assertSee('Texte fehlen');
    }

    public function testSave()
    {
        $this->post(self::URL, [])->assertSessionHasErrors(['title', 'intro', 'entries']);
        $this->post(self::URL, array_replace($this->data(), ['image' => '../../secret']))->assertSessionHasErrors('image');
        $this->assertSame(0, Announcement::count());

        // The order of the form is the order of the window.
        $data = $this->data();
        $data['entries'] = [7 => $data['entries'][0], 3 => ['title' => 'Zweiter', 'detail' => "a\r\nb"] + $data['entries'][0]];
        $announcement = $this->save($data);

        $this->assertSame(['Erster', 'Zweiter'], array_column($announcement->content['entries'], 'title'));
        $this->assertSame("a\nb", $announcement->content['entries'][1]['detail']);

        // Only the translations of the same texts stay.
        $announcement->update(['translations' => ['en' => ['Erster' => 'First', 'Zweiter' => 'Second']]]);
        $data['entries'][3]['title'] = 'Dritter';
        $this->post(self::URL."/{$announcement->id}", $data)->assertSessionHas('admin_success');
        $this->assertSame(['en' => ['Erster' => 'First']], $announcement->refresh()->translations);
    }

    public function testPublish()
    {
        $announcement = $this->save($this->data());

        $this->post(self::URL."/{$announcement->id}/vorschau")->assertRedirect(route('home', ['neuigkeit' => $announcement->id]));
        $this->assertSame([$this->admin->id], Message::whereNotNull('announcement_id')->pluck('recipient_id')->all());
        $this->assertNull($announcement->refresh()->published_at);

        User::factory()->create(['is_enabled' => true, 'is_bot' => true]);
        $count = User::where('is_enabled', true)->where('is_bot', false)->count();

        $this->post(self::URL."/{$announcement->id}/veroeffentlichen")->assertSessionHas('admin_success', fn ($text) => str_contains($text, "{$count} Spieler"));
        $this->assertSame($count, Message::where('announcement_id', $announcement->id)->count());

        $this->post(self::URL."/{$announcement->id}/veroeffentlichen")->assertSessionHas('admin_error');
        $this->assertSame($count, Message::where('announcement_id', $announcement->id)->count());

        $this->delete(self::URL."/{$announcement->id}")->assertSessionHas('admin_success');
        $this->assertSame(0, Announcement::count() + Message::where('announcement_id', $announcement->id)->count());
    }

    public function testTranslate()
    {
        config(['app.default_locale' => 'de', 'game.story.groq_key' => null, 'game.story.cloudflare_key' => null, 'game.story.openrouter_key' => null]);

        $announcement = $this->save($this->data());
        $manager = app(AnnouncementManager::class);

        $this->post(self::URL."/{$announcement->id}/uebersetzen")->assertSessionHas('admin_error');

        config(['game.story.groq_key' => 'test']);
        Http::fake(['api.groq.com/*' => function ($request) {
            $texts = json_decode($request['messages'][1]['content'], true);

            return Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(array_map(fn ($text) => "x {$text}", $texts))]]]]);
        }]);

        $this->post(self::URL."/{$announcement->id}/uebersetzen")->assertSessionHas('admin_success');
        $this->assertSame([], $manager->missing($announcement->refresh(), 'pl'));
        $this->assertSame('x Erster', $announcement->translations['pl']['Erster']);
    }

    public function testDraft()
    {
        $file = json_decode(file_get_contents(database_path('migrations/2026_12_30_000098_announcement.json')), true);
        $announcement = new Announcement($file);

        foreach (['en', 'tr', 'es', 'fr', 'pl'] as $locale) {
            $this->assertSame([], app(AnnouncementManager::class)->missing($announcement, $locale));
        }

        $targets = app(AnnouncementManager::class)->targets();

        foreach ($file['content']['entries'] as $entry) {
            $this->assertFileExists(public_path("images/art/{$entry['image']}.jpg"));
            $this->assertTrue(! $entry['target'] || isset($targets[$entry['target']]));
        }
    }

    public function testPlayer()
    {
        $this->actingAs($this->player)->get(self::URL)->assertNotFound();
        $this->actingAs($this->player)->post(self::URL, $this->data())->assertNotFound();
    }

    protected function save(array $data)
    {
        $this->post(self::URL, $data)->assertSessionHas('admin_success');

        return Announcement::orderByDesc('id')->first();
    }

    protected function data()
    {
        return [
            'image' => 'banner-update',
            'title' => 'Viel Neues',
            'intro' => 'Hallo!',
            'entries' => [['image' => 'moon-1', 'badge' => 'new', 'target' => 'discovery', 'title' => 'Erster', 'text' => 'Kurz', 'detail' => 'Lang']],
        ];
    }
}
