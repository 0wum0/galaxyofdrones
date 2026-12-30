<?php

namespace Tests\Feature\Admin;

use App\Game\AnnouncementManager;
use App\Mail\Letter;
use App\Models\Announcement;
use App\Models\ForumTopic;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Passport\Passport;
use RuntimeException;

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

    public function testMail()
    {
        config(['mail.default' => 'smtp', 'game.announcement.mail_minute' => 2, 'auth.verify_email' => false]);
        Mail::fake();

        $announcement = $this->save($this->data());
        $url = self::URL."/{$announcement->id}";

        $this->post("{$url}/email-vorschau")->assertSessionHas('admin_success');
        Mail::assertSent(Letter::class, 1);

        // Nothing is sent before it is published.
        $this->post("{$url}/email", ['mail' => 'all'])->assertSessionHas('admin_error');
        $this->post("{$url}/veroeffentlichen", ['mail' => 'jeder'])->assertSessionHasErrors('mail');

        User::query()->update(['created_at' => now()->subDay()]);
        User::factory()->create(['is_enabled' => true, 'is_bot' => true, 'created_at' => now()->subDay()]);
        $quiet = User::factory()->create(['is_enabled' => true, 'is_notification_enabled' => false, 'created_at' => now()->subDay()]);
        $manager = app(AnnouncementManager::class);

        $this->post("{$url}/veroeffentlichen", ['mail' => 'all'])->assertSessionHas('admin_success');
        $this->post("{$url}/email", ['mail' => 'all'])->assertSessionHas('admin_error');
        $count = $manager->recipients($announcement->refresh())->count();
        $this->assertGreaterThan(2, $count);

        // Only some per minute, and nobody gets it twice.
        $this->assertSame(2, $manager->mail());
        $this->assertNull($announcement->refresh()->mailed_at);

        for ($i = 0; $i < $count; ++$i) {
            $this->artisan('announcement:run');
        }

        Mail::assertSent(Letter::class, $count + 1);
        Mail::assertSent(Letter::class, fn ($mail) => $mail->hasTo($quiet->email));
        $this->assertNotNull($announcement->refresh()->mailed_at);
        $this->get($url)->assertOk()->assertSee("{$count} von {$count}");

        // The limit of the day also counts for the next one.
        config(['game.announcement.mail_day' => $count + 1]);
        $next = $this->save($this->data());
        $this->post(self::URL."/{$next->id}/veroeffentlichen", ['mail' => 'wanted'])->assertSessionHas('admin_success');
        $this->assertSame(1, $manager->mail());
        $this->assertSame(0, $manager->mail());
        $this->assertSame($count - 1, $manager->recipients($next->refresh())->count());
    }

    public function testMailError()
    {
        config(['mail.default' => 'smtp', 'auth.verify_email' => false]);
        User::query()->update(['created_at' => now()->subDay()]);

        $announcement = $this->save($this->data());
        $manager = app(AnnouncementManager::class);
        $this->post(self::URL."/{$announcement->id}/veroeffentlichen", ['mail' => 'all']);

        $fake = Mail::getFacadeRoot();
        Mail::shouldReceive('to')->twice()->andThrow(new RuntimeException('Zu viele E-Mails'));
        $this->assertSame(0, $manager->mail());
        $this->assertSame(0, $manager->mail());
        $this->assertNull($announcement->refresh()->mailed_at);

        // It goes on later.
        Mail::swap($fake);
        $this->travel(4)->hours();
        $this->assertGreaterThan(1, $manager->mail());
        $this->assertNotNull($announcement->refresh()->mailed_at);
    }

    public function testMove()
    {
        $file = json_decode(file_get_contents(database_path('migrations/2026_12_30_000098_announcement.json')), true);
        $draft = Announcement::create($file);
        $migration = require database_path('migrations/2026_12_30_000099_add_mails_and_newcomers.php');

        // Other websites have not moved.
        $migration->up();
        $this->assertSame($file['content'], $draft->refresh()->content);

        config(['app.url' => 'https://galaxyofdrones.eu']);
        $migration->up();
        $migration->up();
        $entries = $draft->refresh()->content['entries'];
        $this->assertSame('Wir sind umgezogen!', $entries[0]['title']);
        $this->assertCount(count($file['content']['entries']) + 1, $entries);
        $this->assertFileExists(public_path("images/art/{$entries[0]['image']}.jpg"));

        foreach (['en', 'tr', 'es', 'fr', 'pl'] as $locale) {
            $this->assertSame([], app(AnnouncementManager::class)->missing($draft, $locale));
        }

        // The news are already out.
        $draft->update(['published_at' => now()]);
        $migration->up();
        $own = Announcement::whereNull('published_at')->sole();
        $this->assertCount(1, $own->content['entries']);
        $this->assertSame([], app(AnnouncementManager::class)->missing($own, 'fr'));
    }

    public function testChronicle()
    {
        $migration = require database_path('migrations/2026_12_30_000100_add_chronicle.php');
        $migration->up();
        $migration->up();

        $count = count(Announcement::whereNotNull('forum_topic_id')->sole()->content['entries']);
        $extension = require database_path('migrations/2026_12_30_000103_extend_chronicle.php');
        $extension->up();
        $extension->up();

        $chronicle = Announcement::whereNotNull('forum_topic_id')->sole();
        $this->assertCount($count + 4, $chronicle->content['entries']);
        $this->assertSame('Meisterwerke', $chronicle->content['entries'][0]['title']);
        $manager = app(AnnouncementManager::class);
        $url = self::URL."/{$chronicle->id}";

        foreach (['en', 'tr', 'es', 'fr', 'pl'] as $locale) {
            $this->assertSame([], $manager->missing($chronicle, $locale));
        }

        foreach ($chronicle->content['entries'] as $entry) {
            $this->assertFileExists(public_path("images/art/{$entry['image']}.jpg"));
            $this->assertArrayHasKey($entry['target'] ?? 'task', $manager->targets());
        }

        // It is not a piece of news.
        $this->assertNull($manager->latest());
        $this->assertNull($manager->publish($chronicle));
        $this->get(self::URL)->assertOk()->assertSee('Thema im Forum');
        $this->get($url)->assertOk()->assertSee('Im Forum ansehen')->assertDontSee('Veröffentlichen</button>', false);
        $this->post("{$url}/vorschau")->assertRedirect(route('home', ['thema' => $chronicle->forum_topic_id]));

        Passport::actingAs($this->player);
        $topic = fn ($locale = 'de') => $this->withHeader('Accept-Language', $locale)->getJson("/api/forum/topic/{$chronicle->forum_topic_id}")->assertOk()->json();
        $page = $topic()['posts']['data'][0]['chronicle'];
        $this->assertCount(11, $page['chapters']);
        $this->assertCount(count($chronicle->content['entries']), collect($page['chapters'])->flatMap(fn ($chapter) => $chapter['entries']));
        $this->assertFalse($topic()['posts']['data'][0]['can_edit']);

        // The answers are normal posts.
        $this->postJson("/api/forum/topic/{$chronicle->forum_topic_id}", ['body' => 'Toll!'])->assertSuccessful();
        $this->assertNull($topic()['posts']['data'][1]['chronicle']);

        // New news are added by themselves.
        $this->actingAs($this->admin, 'web');
        auth()->shouldUse('web');
        $news = $this->save($this->data());
        $manager->publish($news);
        $this->assertSame('Erster', $topic()['posts']['data'][0]['chronicle']['chapters'][0]['entries'][0]['title']);

        app()->setLocale('fr');
        $this->assertSame($chronicle->translations['fr'][$chronicle->content['title']], $manager->chronicle($chronicle)['title']);
        app()->setLocale('de');

        // The administrator can change it.
        $this->actingAs($this->admin, 'web');
        auth()->shouldUse('web');
        $content = $chronicle->content;
        $content['title'] = 'Alles Neue';
        $content['entries'] = array_slice($content['entries'], 0, 30);
        $this->post($url, ['image' => $chronicle->image] + $content)->assertSessionHas('admin_success');
        $this->assertSame('Alles Neue', $chronicle->refresh()->topic->title);
        $this->assertSame($content['entries'][0]['chapter'], $chronicle->content['entries'][0]['chapter']);

        $this->delete($url);
        $this->assertNull(ForumTopic::find($chronicle->forum_topic_id));
        $this->assertNull(Announcement::find($chronicle->id));
    }

    public function testMonuments()
    {
        foreach (['000100_add_chronicle', '000103_extend_chronicle', '000104_announce_monuments', '000104_announce_monuments'] as $name) {
            (require database_path("migrations/2026_12_30_{$name}.php"))->up();
        }

        $manager = app(AnnouncementManager::class);
        $draft = Announcement::whereNull('forum_topic_id')->sole();
        $chronicle = Announcement::whereNotNull('forum_topic_id')->sole();

        $this->assertNull($draft->published_at);
        $this->assertFileExists(public_path("images/mail/{$draft->image}.jpg"));

        foreach (['en', 'tr', 'es', 'fr', 'pl'] as $locale) {
            $this->assertSame([], $manager->missing($draft, $locale));
        }

        foreach ($draft->content['entries'] as $entry) {
            $this->assertFileExists(public_path("images/art/{$entry['image']}.jpg"));
            $this->assertArrayHasKey($entry['target'] ?? 'task', $manager->targets());
        }

        $this->post(self::URL."/{$draft->id}/vorschau")->assertRedirect();
        $manager->publish($draft);

        // The topic of the forum shows everything only once.
        $titles = collect($manager->chronicle($chronicle)['chapters'])->flatMap(fn ($chapter) => array_column($chapter['entries'], 'title'));
        $this->assertSame($titles->unique()->count(), $titles->count());
        $this->assertTrue($titles->contains($manager->show($draft)['entries'][0]['title']));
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
