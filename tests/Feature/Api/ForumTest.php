<?php

namespace Tests\Feature\Api;

use App\Game\AccountManager;
use App\Models\Block;
use App\Models\ForumCategory;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\Report;
use App\Models\TeamLog;
use App\Models\User;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class ForumTest extends AdminTestCase
{
    protected $other;
    protected $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        config()->set('app.default_locale', 'de');
        app()->setLocale('de');

        $this->other = $this->start(User::factory()->create(['username' => 'forscherin']), 3000);
        $this->category = $this->category(['read_access' => 'all', 'topic_access' => 'all', 'has_status' => true]);

        Passport::actingAs($this->player);
    }

    protected function category(array $where)
    {
        return ForumCategory::whereNotNull('parent_id')->where($where)->firstOrFail();
    }

    protected function topic(?ForumCategory $category = null, $body = 'Mein Text')
    {
        return $this->postJson('/api/forum/topic', [
            'category_id' => ($category ?? $this->category)->id, 'title' => 'Mein Thema', 'body' => $body,
        ])->assertOk()->json('id');
    }

    protected function role(User $user, $role)
    {
        $user->forceFill(['role' => $role])->save();
    }

    public function testCategories()
    {
        $names = fn () => collect($this->getJson('/api/forum')->assertOk()->json('groups'))->flatMap(fn ($group) => $group['categories'])->pluck('id');
        $intern = $this->category(['read_access' => 'team']);
        $news = $this->category(['topic_access' => 'team', 'read_access' => 'all']);

        $this->assertNotContains($intern->id, $names());
        $this->getJson("/api/forum/topic?category={$intern->id}")->assertNotFound();
        $this->postJson('/api/forum/topic', ['category_id' => $news->id, 'title' => 'Hallo', 'body' => 'Hallo'])->assertStatus(403);

        $this->role($this->player, User::ROLE_MODERATOR);

        $this->assertContains($intern->id, $names());
        $this->topic($news);
    }

    public function testTopicAndUnread()
    {
        $id = $this->topic();

        $this->assertSame(0, $this->getJson('/api/sync')->json('forum.unread') - $this->officialCount());

        Passport::actingAs($this->other);
        $this->postJson('/api/forum/read')->assertOk();
        $this->assertSame(0, $this->getJson('/api/sync')->json('forum.unread'));
        $this->postJson("/api/forum/topic/{$id}", ['body' => "> spieler-zwei schrieb:\n> Mein Text\n\nStimmt <b>so</b>"])->assertOk();

        Passport::actingAs($this->player);
        $this->postJson('/api/forum/read')->assertOk();
        Passport::actingAs($this->other);
        $this->postJson("/api/forum/topic/{$id}", ['body' => 'Noch etwas'])->assertOk();
        Passport::actingAs($this->player);

        $this->assertSame(1, $this->getJson('/api/sync')->json('forum.unread'));

        $response = $this->getJson("/api/forum/topic/{$id}")->assertOk();
        $this->assertCount(3, $response->json('posts.data'));
        $this->assertStringContainsString('<blockquote>', $response->json('posts.data.1.body'));
        $this->assertStringNotContainsString('<b>', $response->json('posts.data.1.body'));
        $this->assertSame([false, false, true], array_column($response->json('posts.data'), 'is_new'));
        $this->assertSame(0, $this->getJson('/api/sync')->json('forum.unread'));

        $this->getJson('/api/forum/topic?q=Stimmt')->assertJsonPath('topics.data.0.id', $id);
    }

    protected function officialCount()
    {
        return ForumTopic::where('is_official', true)->whereHas('category', fn ($query) => $query->where('read_access', 'all'))->count();
    }

    public function testEditLikeAndDelete()
    {
        $id = $this->topic();
        $post = ForumPost::where('topic_id', $id)->first();

        $this->postJson("/api/forum/post/{$post->id}/like")->assertStatus(403);
        $this->putJson("/api/forum/post/{$post->id}", ['body' => 'Neuer Text'])->assertOk();

        Passport::actingAs($this->other);
        $this->putJson("/api/forum/post/{$post->id}", ['body' => 'Fremd'])->assertStatus(403);
        $this->deleteJson("/api/forum/post/{$post->id}")->assertStatus(403);
        $this->postJson("/api/forum/post/{$post->id}/like")->assertOk();
        $this->getJson("/api/forum/topic/{$id}")
            ->assertJsonPath('posts.data.0.text', 'Neuer Text')
            ->assertJsonPath('posts.data.0.like_count', 1)
            ->assertJsonPath('posts.data.0.is_liked', true);

        Block::create(['user_id' => $this->other->id, 'blocked_id' => $this->player->id]);
        $this->getJson("/api/forum/topic/{$id}")->assertJsonPath('posts.data.0.is_blocked', true);

        $this->postJson('/api/report', ['type' => 'post', 'target' => $post->id, 'reason' => 'insult'])->assertOk();
        $this->assertSame('Neuer Text', Report::first()->content);

        Passport::actingAs($this->player);
        $this->deleteJson("/api/forum/post/{$post->id}")->assertOk();
        $this->assertNull(ForumTopic::find($id));
    }

    public function testTeam()
    {
        $id = $this->topic();
        $post = ForumPost::where('topic_id', $id)->first();

        Passport::actingAs($this->other);
        $this->putJson("/api/forum/topic/{$id}", ['is_closed' => true])->assertStatus(403);
        $this->putJson('/api/forum/mute/spieler-zwei', ['days' => 1])->assertStatus(403);

        $this->role($this->other, User::ROLE_MODERATOR);

        $this->putJson("/api/forum/topic/{$id}", ['is_pinned' => true, 'is_closed' => true, 'status' => 'planned'])->assertOk();
        $this->putJson('/api/forum/mute/spieler-zwei', ['days' => 1])->assertOk();
        $this->putJson('/api/forum/mute/chef', ['days' => 1])->assertStatus(403);
        $this->putJson("/api/forum/post/{$post->id}", ['body' => 'Angepasst'])->assertOk();
        $this->assertGreaterThanOrEqual(3, TeamLog::count());

        Passport::actingAs($this->player->fresh());
        $this->getJson("/api/forum/topic/{$id}")->assertJsonPath('topic.status', 'planned')->assertJsonPath('topic.can_reply', false);
        $this->postJson('/api/forum/topic', ['category_id' => $this->category->id, 'title' => 'Noch eins', 'body' => 'Text'])->assertStatus(422);
    }

    public function testDeletedAccount()
    {
        $id = $this->topic();

        Passport::actingAs($this->other);
        $this->postJson("/api/forum/topic/{$id}", ['body' => "> spieler-zwei schrieb:\n> Mein Text\n\nJa"])->assertOk();

        app(AccountManager::class)->delete($this->player->fresh());

        $response = $this->getJson("/api/forum/topic/{$id}")->assertOk()->assertJsonPath('posts.data.0.author.username', null);
        $this->assertStringNotContainsString('spieler-zwei', $response->json('posts.data.1.text'));
    }
}
