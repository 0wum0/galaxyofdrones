<?php

namespace Tests\Feature\Api;

use App\Game\AnnouncementManager;
use App\Models\Announcement;
use App\Models\Message;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Passport\Passport;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    protected $user;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        // The first player can be the administrator.
        User::factory()->create(['is_enabled' => true]);
        $this->user = User::factory()->create(['is_enabled' => true, 'locale' => 'en', 'started_at' => Carbon::now()->subDay(), 'created_at' => Carbon::now()->subDay()]);

        Passport::actingAs($this->user);
    }

    public function testWindow()
    {
        $manager = app(AnnouncementManager::class);
        $draft = $this->announcement();

        $this->assertNull($manager->unseen($this->user));
        $this->getJson('/api/announcement')->assertOk()->assertJsonPath('announcement', null);
        $this->getJson("/api/announcement/{$draft->id}")->assertNotFound();
        $this->putJson("/api/announcement/{$draft->id}")->assertNotFound();

        $manager->publish($draft);

        $this->assertSame($draft->id, $manager->unseen($this->user));
        $this->getJson("/api/announcement/{$draft->id}")->assertOk()
            ->assertJsonPath('announcement.title', 'Hello')
            ->assertJsonPath('announcement.intro', 'Willkommen')
            ->assertJsonPath('announcement.entries.0.event', 'fleets-click')
            ->assertJsonPath('announcement.entries.0.detail', 'Kurz');

        $this->putJson("/api/announcement/{$draft->id}")->assertOk();
        $this->assertNull($manager->unseen($this->user->refresh()));

        // Who comes later does not know how it was before.
        $new = User::factory()->create(['is_enabled' => true, 'started_at' => Carbon::now(), 'created_at' => Carbon::now()->addMinute()]);
        $this->assertNull($manager->unseen($new));
    }

    public function testMessage()
    {
        $manager = app(AnnouncementManager::class);
        $announcement = $this->announcement();
        $manager->publish($announcement);

        Message::factory()->count(12)->create(['recipient_id' => $this->user->id, 'sender_id' => null, 'type' => null, 'created_at' => Carbon::now()->addMinute()]);

        $place = $this->postJson("/api/announcement/{$announcement->id}/message")->assertOk()->assertJsonPath('page', 2)->json();
        $messages = $this->getJson('/api/message?type=system&page=2')->assertOk()->json('data');
        $message = collect($messages)->firstWhere('id', $place['id']);

        $this->assertSame('news', $message['type']);
        $this->assertSame('Hello', $message['announcement']['title']);
        $this->assertSame(1, Message::where('recipient_id', $this->user->id)->whereNotNull('announcement_id')->count());
    }

    protected function announcement()
    {
        return Announcement::create([
            'image' => 'banner-update',
            'content' => ['title' => 'Hallo', 'intro' => 'Willkommen', 'outro' => '', 'entries' => [
                ['image' => 'moon-1', 'badge' => 'new', 'target' => 'fleets', 'title' => 'Flotten', 'text' => 'Kurz', 'detail' => ''],
            ]],
            'translations' => ['en' => ['Hallo' => 'Hello']],
        ]);
    }
}
