<?php

namespace Tests\Feature\Api;

use App\Game\FaqManager;
use App\Game\MailboxManager;
use App\Game\NewsManager;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessageSended;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class MailboxTest extends AdminTestCase
{
    protected $other;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('app.default_locale', 'de');
        app()->setLocale('de');

        $this->other = $this->start(User::factory()->create(['username' => 'freundin']), 3000);

        Passport::actingAs($this->player);
    }

    protected function message(array $data)
    {
        $message = Message::create($data + ['recipient_id' => $this->player->id, 'message' => 'Hallo']);

        $this->player->notify(new MessageSended($message->id, false));

        return $message;
    }

    protected function counts()
    {
        return array_filter($this->getJson('/api/user')->json('mailbox'));
    }

    public function testCategories()
    {
        $chat = $this->message(['sender_id' => $this->other->id]);
        $system = $this->message([]);
        $spy = $this->message(['type' => MailboxManager::TYPE_SPY]);
        app(MailboxManager::class)->welcome($this->player);

        $this->assertEquals(['players' => 1, 'system' => 2, 'espionage' => 1], $this->counts());

        $response = $this->getJson('/api/message?type=system')->assertOk()->assertJsonCount(2, 'data');
        $this->assertContains($system->id, $response->json('new_ids'));
        $this->assertNotContains($spy->id, array_column($response->json('data'), 'id'));
        $this->assertContains('welcome', array_column($response->json('data'), 'type'));

        // The scouts and the listening posts have separate lists.
        $this->getJson('/api/battle-log?type=scout')->assertOk()->assertJsonPath('new_ids', []);
        $this->assertEquals(['players' => 1, 'espionage' => 1], $this->counts());
        $this->getJson('/api/message?type=spy')->assertJsonPath('new_ids', [$spy->id])->assertJsonCount(1, 'data');

        $this->getJson('/api/message/conversation')->assertOk()
            ->assertJsonPath('data.0.username', 'freundin')->assertJsonPath('data.0.new_count', 1);

        $this->postJson('/api/message/read')->assertOk();
        $this->assertSame([], $this->counts());
        $this->assertNotNull($chat->fresh());
    }

    public function testHelp()
    {
        foreach (['de', 'en'] as $locale) {
            app()->setLocale($locale);

            $areas = app(FaqManager::class)->areas();

            $this->assertSame(array_keys(trans('faq.areas')), array_column($areas, 'key'));
        }

        foreach (FaqManager::AREAS as [$image]) {
            $this->assertFileExists(resource_path("images/art/{$image}.jpg"));
            $this->assertNotEmpty(NewsManager::image($image));
        }
    }
}
