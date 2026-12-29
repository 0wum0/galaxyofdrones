<?php

namespace Tests\Feature\Api;

use App\Game\AccountManager;
use App\Game\AllianceManager;
use App\Models\AllianceMessage;
use App\Models\ChatMessage;
use App\Models\Message;
use App\Models\News;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Tests\Feature\Admin\AdminTestCase;

class AccountTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['game.backup.directory' => sys_get_temp_dir().'/galaxy-account-'.getmypid()]);
        File::ensureDirectoryExists(config('game.backup.directory'));

        $this->actingAs($this->player);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(config('game.backup.directory'));

        parent::tearDown();
    }

    protected function remove(array $data = [])
    {
        return $this->postJson(route('account_delete'), $data + ['password' => 'secret', 'is_confirmed' => true]);
    }

    public function testIsRefused()
    {
        $this->remove(['password' => 'wrong'])->assertJsonValidationErrors('password');
        $this->remove(['is_confirmed' => false])->assertJsonValidationErrors('is_confirmed');

        $this->assertModelExists($this->player);
        $this->assertAuthenticatedAs($this->player);

        $this->actingAs($this->admin);
        $this->remove()->assertForbidden();
        $this->assertModelExists($this->admin);
    }

    public function testDeletes()
    {
        $other = $this->start(User::factory()->create(['username' => 'anderer']), 3000);
        $planet = $this->player->capital;
        $this->player->update(['energy' => 100000]);

        app(AllianceManager::class)->create($this->player, ['name' => 'Die Letzten', 'tag' => 'DL', 'description' => '', 'is_open' => true]);
        $alliance = $this->player->fresh()->alliance;
        app(AllianceManager::class)->join($other, $alliance);

        app(AllianceManager::class)->write($this->player->fresh(), 'Mein Text im Chat');
        ChatMessage::create(['user_id' => $this->player->id, 'message' => 'Global']);
        Message::create(['sender_id' => $this->player->id, 'recipient_id' => $other->id, 'message' => 'Hallo']);
        $news = News::create(['type' => 'path', 'image' => 'news-record', 'data' => [
            'user' => $this->player->username, 'path' => ['messages.technology.paths.warrior.name'],
        ]]);

        $this->remove()->assertOk()->assertJson(['url' => route('login')]);

        $this->assertGuest();
        $this->assertModelMissing($this->player);
        $this->assertNull($planet->fresh()->user_id);
        $this->assertSame(0, Message::where('message', 'Hallo')->count() + ChatMessage::count());
        $this->assertModelExists($other);

        $this->assertSame(0, AllianceMessage::where('message', 'Mein Text im Chat')->count());

        // The name is gone, too.
        $this->assertStringContainsString(trans('messages.account.deleted_player'), $news->fresh()->title.$news->fresh()->body);
        $this->assertSame(0, News::where('data', 'like', '%'.$this->player->username.'%')->count());
        $this->assertSame(0, AllianceMessage::where('message', $this->player->username)->count());
    }

    public function testBackupDoesNotBringItBack()
    {
        $attributes = $this->player->fresh()->getAttributes();

        $this->remove()->assertOk();

        // Another player with the same number is not deleted.
        $other = User::factory()->create(['id' => $attributes['id'], 'created_at' => '2020-01-01 00:00:00']);
        app(AccountManager::class)->repeat();
        $this->assertModelExists($other);

        $other->forceFill(['created_at' => $attributes['created_at']])->saveQuietly();
        app(AccountManager::class)->repeat();
        $this->assertModelMissing($other);
    }
}
