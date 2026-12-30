<?php

namespace Tests\Feature\Api;

use App\Game\ModerationManager;
use App\Models\Message;
use App\Models\Report;
use App\Models\User;
use Carbon\Carbon;
use Laravel\Passport\Passport;
use Tests\Feature\Admin\AdminTestCase;

class ReportTest extends AdminTestCase
{
    protected $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeSecond();
        config()->set('app.default_locale', 'de');
        app()->setLocale('de');

        $this->other = $this->start(User::factory()->create(['username' => 'frecher-kerl']), 3000);

        Passport::actingAs($this->player);
    }

    protected function report(array $data)
    {
        return $this->postJson('/api/report', $data + ['reason' => 'insult']);
    }

    public function testReports()
    {
        $message = Message::create(['sender_id' => $this->other->id, 'recipient_id' => $this->player->id, 'message' => 'Du Alien']);

        $this->report(['type' => 'message', 'target' => $message->id, 'text' => 'Gemein'])->assertOk();
        $this->report(['type' => 'message', 'target' => $message->id])->assertJsonValidationErrors('reason');
        $this->report(['type' => 'profile', 'target' => 'frecher-kerl'])->assertOk();

        // The copy stays if the player deletes the message.
        $message->delete();
        $report = Report::first();
        $this->assertSame([$this->other->id, $this->player->id, 'Du Alien', 'Gemein'], [$report->user_id, $report->reporter_id, $report->content, $report->text]);
        $this->assertSame(2, Message::where('recipient_id', $this->admin->id)->count());
    }

    public function testIsRefused()
    {
        $foreign = Message::create(['sender_id' => $this->other->id, 'recipient_id' => $this->admin->id, 'message' => 'Geheim']);
        $bot = User::factory()->create(['is_bot' => true]);

        $this->report(['type' => 'message', 'target' => $foreign->id])->assertNotFound();
        $this->report(['type' => 'chat', 'target' => 1])->assertNotFound();
        $this->report(['type' => 'profile', 'target' => $this->player->username])->assertJsonValidationErrors('reason');
        $this->report(['type' => 'profile', 'target' => $bot->username])->assertJsonValidationErrors('reason');
        $this->report(['type' => 'profile', 'target' => 'frecher-kerl', 'reason' => 'x'])->assertJsonValidationErrors('reason');

        $this->assertSame(0, Report::count());
    }

    public function testAdministratorBlocks()
    {
        $this->report(['type' => 'profile', 'target' => 'frecher-kerl'])->assertOk();
        $url = route('admin_reports_update', $this->other);
        $ids = Report::pluck('id')->all();

        $this->actingAs($this->player, 'web')->post($url, ['ids' => $ids, 'action' => 'ban_3'])->assertNotFound();

        $this->actingAs($this->admin, 'web');
        $this->get(route('admin_reports'))->assertOk()->assertSee('frecher-kerl')->assertSee('Beleidigung');
        $this->post($url, ['ids' => $ids, 'action' => 'ban_3', 'note' => 'Bitte freundlich'])->assertSessionHas('admin_success');
        $this->post($url, ['ids' => $ids, 'action' => 'ban'])->assertSessionHas('admin_error');

        $user = $this->other->fresh();
        $this->assertFalse((bool) $user->is_enabled);
        $this->assertEquals(Carbon::now()->addDays(3), $user->banned_until);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->where('message', 'like', '%frecher-kerl%')->count());
        $this->get(route('admin_reports'))->assertOk()->assertSee('Bitte freundlich');

        // The reason is only shown with the right password.
        auth('web')->logout();
        $login = fn ($password) => $this->post(route('login'), ['username_or_email' => 'frecher-kerl', 'password' => $password]);
        $login('falsch')->assertSessionHasErrors(['username_or_email' => trans('auth.failed')]);
        $login('secret');
        $this->assertStringContainsString('Bitte freundlich', session('errors')->first('username_or_email'));
        $this->assertGuest('web');

        $this->travel(4)->days();
        app(ModerationManager::class)->run();
        $this->assertTrue((bool) $user->fresh()->is_enabled);
        $this->assertNull($user->fresh()->ban_reason);

        $this->travel(200)->days();
        app(ModerationManager::class)->run();
        $this->assertSame(0, Report::count());
    }

    public function testAdministratorWarns()
    {
        $this->report(['type' => 'profile', 'target' => 'frecher-kerl', 'reason' => 'spam'])->assertOk();

        $this->actingAs($this->admin, 'web')
            ->post(route('admin_reports_update', $this->other), ['ids' => Report::pluck('id')->all(), 'action' => 'warn'])
            ->assertSessionHas('admin_success');

        $this->assertTrue((bool) $this->other->fresh()->is_enabled);
        $this->assertStringContainsString('Werbung oder Spam', Message::where('recipient_id', $this->other->id)->value('message'));

        app(ModerationManager::class)->ban($this->other, 0, 'Test');
        $this->travel(400)->days();
        app(ModerationManager::class)->run();
        $this->assertFalse((bool) $this->other->fresh()->is_enabled);
        $this->post(route('admin_reports_release', $this->other))->assertSessionHas('admin_success');
        $this->assertTrue((bool) $this->other->fresh()->is_enabled);
    }
}
