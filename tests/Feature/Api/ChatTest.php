<?php

namespace Tests\Feature\Api;

use App\Game\ChatManager;
use App\Models\Alliance;
use App\Models\AllianceMessage;
use App\Models\Block;
use App\Models\ChatMessage;
use App\Models\Report;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;

class ChatTest extends FleetTestCase
{
    protected User $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->other = User::factory()->create([
            'username' => 'berta', 'started_at' => Carbon::now(), 'created_at' => Carbon::now()->subDay(),
        ]);
    }

    public function testGlobal()
    {
        $this->say('Hello <b>  there');

        $this->by($this->player);
        $this->assertSame(1, $this->unread('global'));

        $this->getJson('/api/chat/global')->assertOk()
            ->assertJsonPath('messages.0.message', 'Hello <b> there')
            ->assertJsonPath('messages.0.username', 'berta')
            ->assertJsonPath('messages.0.is_own', false)
            ->assertJsonPath('messages.0.can_delete', false)
            ->assertJsonPath('has_more', false);
        $this->assertSame(0, $this->unread('global'));

        $this->postJson('/api/chat/global', ['message' => " \u{202E} "])->assertStatus(422);
        $this->postJson('/api/chat/global', ['message' => str_repeat('a', 501)])->assertStatus(422);
        $this->postJson('/api/chat/global', ['message' => 'Hallo'])->assertOk();
        $this->postJson('/api/chat/global', ['message' => 'Hallo'])->assertStatus(422);
        $this->assertSame(0, $this->unread('global'));

        // The messages of a blocked player are not shown and not counted.
        Block::create(['user_id' => $this->player->id, 'blocked_id' => $this->other->id]);
        $this->say('Again');
        $this->by($this->player);
        $this->assertSame(0, $this->unread('global'));
        $this->assertCount(1, $this->getJson('/api/chat/global')->json('messages'));

        $this->getJson('/api/chat/other')->assertNotFound();
        config(['game.chat.is_enabled' => false]);
        $this->getJson('/api/chat/global')->assertNotFound();
        $this->getJson('/api/sync')->assertOk()->assertJsonPath('chat', null);
    }

    public function testPages()
    {
        foreach (range(1, ChatManager::PAGE + 5) as $number) {
            ChatMessage::create(['user_id' => $this->other->id, 'message' => "Text {$number}"]);
        }

        $this->by($this->player);
        $page = $this->getJson('/api/chat/global')->assertJsonPath('has_more', true)->json('messages');
        $this->assertSame('Text 6', $page[0]['message']);

        $this->getJson("/api/chat/global?before={$page[0]['id']}")
            ->assertJsonPath('has_more', false)
            ->assertJsonCount(5, 'messages');
    }

    public function testTeam()
    {
        $id = $this->say('Spam');

        $this->by($this->player);
        $this->deleteJson("/api/chat/global/{$id}")->assertForbidden();

        $this->postJson('/api/report', ['type' => 'global', 'target' => $id, 'reason' => 'spam'])->assertOk();
        $this->assertSame('Spam', Report::first()->content);
        $this->assertSame($this->other->id, Report::first()->user_id);

        $this->player->forceFill(['role' => User::ROLE_MODERATOR])->save();
        $this->by($this->player->fresh());
        $this->getJson('/api/chat/global')->assertJsonPath('messages.0.can_delete', true);
        $this->deleteJson("/api/chat/global/{$id}")->assertOk();
        $this->assertSame(0, ChatMessage::count());
        $this->assertDatabaseHas('team_logs', ['action' => 'chat_delete', 'text' => 'berta: Spam']);

        $this->other->forceFill(['muted_until' => Carbon::now()->addDay()])->save();
        $this->by($this->other->fresh());
        $this->postJson('/api/chat/global', ['message' => 'Hallo'])->assertStatus(422);
    }

    public function testAlliance()
    {
        $this->by($this->player);
        $this->getJson('/api/sync')->assertJsonPath('chat.alliance', null);
        $this->getJson('/api/chat/alliance')->assertNotFound();
        $this->postJson('/api/chat/alliance', ['message' => 'Hallo'])->assertNotFound();

        $alliance = Alliance::create(['name' => 'Bund', 'tag' => 'BND', 'is_open' => true]);

        foreach ([$this->player, $this->other] as $user) {
            $user->forceFill(['alliance_id' => $alliance->id, 'alliance_role' => 0])->save();
        }

        $message = $alliance->messages()->create(['user_id' => $this->other->id, 'message' => 'Kommt online']);
        $alliance->messages()->create(['user_id' => $this->other->id, 'message' => 'berta', 'event' => 'joined']);

        $this->by($this->player->fresh());
        $this->assertSame(1, $this->unread('alliance'));
        $this->getJson('/api/chat/alliance')->assertOk()
            ->assertJsonPath('messages.0.message', 'Kommt online')
            ->assertJsonPath('messages.1.event', trans('messages.alliance.event.joined', ['username' => 'berta']))
            ->assertJsonPath('alliance_count', 0);
        $this->assertSame(0, $this->unread('alliance'));

        $this->postJson('/api/chat/alliance', ['message' => 'Bin da'])->assertOk();
        $this->assertSame('Bin da', AllianceMessage::latest('id')->first()->message);
        $this->assertSame(0, ChatMessage::count());

        // Another alliance can not be read by its numbers.
        $foreign = Alliance::create(['name' => 'Rest', 'tag' => 'RST', 'is_open' => true]);
        $this->player->forceFill(['alliance_id' => $foreign->id])->save();
        $this->by($this->player->fresh());
        $this->assertCount(0, $this->getJson('/api/chat/alliance')->json('messages'));
        $this->postJson("/api/chat/alliance/{$message->id}/translate")->assertNotFound();
    }

    public function testTranslate()
    {
        $id = $this->say('Hello there');
        $answer = fn ($text) => ['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(['text' => $text])]]]];

        Http::preventStrayRequests();
        Http::fake([
            'api.groq.com/*' => Http::sequence()->push(['error' => ['message' => 'limit']], 429)->push($answer('Nie')),
            'openrouter.ai/*' => Http::response($answer('Hallo du')),
        ]);

        $this->by($this->player);

        // The paid service is never used for it.
        config(['game.story.api_key' => 'paid']);
        $this->postJson("/api/chat/global/{$id}/translate")->assertStatus(503)->assertJsonPath('problem', null);
        Http::assertNothingSent();

        // The team learns the reason.
        $this->player->forceFill(['role' => User::ROLE_ADMIN])->save();
        $this->postJson("/api/chat/global/{$id}/translate")->assertStatus(503)
            ->assertJsonPath('problem', trans('messages.chat.translate_setup'));

        config(['game.story.groq_key' => 'free', 'game.story.openrouter_key' => 'free']);
        $this->postJson("/api/chat/global/{$id}/translate")->assertOk()->assertJsonPath('text', 'Hallo du');
        $this->postJson("/api/chat/global/{$id}/translate")->assertOk()->assertJsonPath('text', 'Hallo du');
        $this->by($this->other);
        $this->postJson("/api/chat/global/{$id}/translate")->assertOk()->assertJsonPath('text', 'Hallo du');
        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => str_contains($request->body(), 'berta'));

        config(['game.chat.translation_limit' => 0]);
        $id = $this->say('Something else');
        $this->by($this->player);
        $this->postJson("/api/chat/global/{$id}/translate")->assertStatus(503);
    }

    public function testClear()
    {
        $old = ChatMessage::create(['user_id' => $this->other->id, 'message' => 'Alt']);
        ChatMessage::whereKey($old->id)->toBase()->update(['created_at' => Carbon::now()->subDays(31)]);
        $this->say('Neu');

        $this->artisan('moderation:run')->assertExitCode(0);
        $this->assertSame(['Neu'], ChatMessage::pluck('message')->all());
    }

    protected function say($text)
    {
        $this->by($this->other);
        $this->postJson('/api/chat/global', ['message' => $text])->assertOk();

        return ChatMessage::max('id');
    }

    protected function unread($channel)
    {
        return $this->getJson('/api/sync')->assertOk()->json("chat.{$channel}.unread");
    }
}
