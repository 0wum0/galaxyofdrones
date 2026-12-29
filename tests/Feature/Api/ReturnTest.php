<?php

namespace Tests\Feature\Api;

use App\Game\PushManager;
use App\Game\ReturnManager;
use App\Models\Message;
use App\Models\PushMessage;
use App\Notifications\ReturnReminder;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

class ReturnTest extends EnemyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now(config('game.admin_timezone'))->setTime(12, 0));
        $this->away(5);
        $this->other->update(['last_login' => now(), 'seen_at' => now()]);
    }

    protected function away($days)
    {
        $this->player->fresh()->update(['last_login' => now()->subDays($days), 'seen_at' => now()->subDays($days)]);
    }

    public function testNothingWithoutConsent()
    {
        Notification::fake();

        $this->artisan('return:run');
        Notification::assertNotSentTo($this->player, ReturnReminder::class);
        $this->assertSame(0, $this->player->fresh()->return_stage);

        // The new kind of push message is off until the player chooses it.
        $this->assertNotContains('return', PushManager::defaultTypes());
        app(PushManager::class)->subscribe($this->player, 'https://example.com/a', 'a', 'b', ['return']);
        $this->artisan('return:run');
        $this->assertSame(1, PushMessage::where('type', 'return')->count());
        Notification::assertNotSentTo($this->player, ReturnReminder::class);
    }

    public function testTwoMessagesAndGift()
    {
        Notification::fake();
        app(ReturnManager::class)->answer($this->player, true);

        // Not at night.
        $this->travelTo(now(config('game.admin_timezone'))->setTime(22, 0));
        $this->assertSame(0, app(ReturnManager::class)->run());
        $this->travelTo(now(config('game.admin_timezone'))->setTime(12, 0));

        $this->artisan('return:run');
        $this->artisan('return:run');
        Notification::assertSentToTimes($this->player, ReturnReminder::class, 1);
        Notification::assertNotSentTo($this->other, ReturnReminder::class);

        $this->away(20);
        $this->travel(2)->days();
        $this->other->update(['last_login' => now(), 'seen_at' => now()]);
        $this->artisan('return:run');
        Notification::assertSentToTimes($this->player, ReturnReminder::class, 2);

        // That was the last one.
        $this->travel(60)->days();
        $this->other->update(['last_login' => now(), 'seen_at' => now()]);
        $this->artisan('return:run');
        Notification::assertSentToTimes($this->player, ReturnReminder::class, 2);

        $before = $this->player->fresh();
        $this->by($this->player)->getJson('/api/away')->assertOk();
        $this->by($this->player)->getJson('/api/away')->assertOk();
        $after = $this->player->fresh();
        $this->assertEquals(4, $after->solarion - $before->solarion);
        $this->assertGreaterThanOrEqual(2000 * $before->level, $after->energy - $before->energy);
        $this->assertSame(0, $after->return_stage);
        $this->assertSame(1, Message::where('recipient_id', $this->player->id)->where('message', 'like', '%2 000%')
            ->orWhere('message', 'like', '%'.number_format(2000 * $before->level).'%')->count());

        // The next absence starts again.
        $this->away(5);
        $this->artisan('return:run');
        Notification::assertSentToTimes($this->player, ReturnReminder::class, 3);
    }

    public function testMail()
    {
        $mail = null;
        Event::listen(MessageSending::class, function ($event) use (&$mail) {
            $mail = $event->message;
        });

        app(ReturnManager::class)->answer($this->player, true);
        $this->artisan('return:run');
        $this->assertNotNull($mail);

        $html = $mail->getHtmlBody();
        $url = URL::signedRoute('return_stop', ['user' => $this->player->id]);

        $this->assertStringContainsString($this->player->username, $mail->getSubject());
        $this->assertStringContainsString('banner-return.jpg', $html);
        $this->assertStringContainsString(e($url), $html);
        $this->assertStringContainsString(route('imprint'), $html);
        $this->assertSame("<{$url}>", $mail->getHeaders()->get('List-Unsubscribe')->getBody());

        // Only the button changes something.
        $this->get($url)->assertOk()->assertSee(trans('messages.return.stop.button'));
        $this->assertNotNull($this->player->fresh()->return_consent_at);
        $this->post($url)->assertOk()->assertSee(trans('messages.return.stop.done'));
        $this->assertNull($this->player->fresh()->return_consent_at);
        $this->post(str_replace('signature=', 'signature=0', $url))->assertForbidden();
        $this->get('/erinnerung/'.$this->other->id)->assertForbidden();
    }

    public function testQuestion()
    {
        $manager = app(ReturnManager::class);
        $this->player->update(['experience' => 100000000]);
        $this->assertTrue($manager->canAsk($this->player->fresh()));

        $this->by($this->player)->putJson('/api/return', ['is_accepted' => false])->assertNoContent();
        $this->assertFalse($manager->canAsk($this->player->fresh()));
        $this->assertNull($this->player->fresh()->return_consent_at);

        $values = ['email' => $this->player->email, 'is_notification_enabled' => true];
        $this->by($this->player)->putJson('/api/user', $values + ['is_return_enabled' => true])->assertOk();
        $this->assertNotNull($this->player->fresh()->return_consent_at);
        $this->by($this->player)->getJson('/api/user')->assertJsonPath('is_return_enabled', true);
        $this->putJson('/api/user', $values)->assertOk();
        $this->assertNotNull($this->player->fresh()->return_consent_at);
        $this->putJson('/api/user', $values + ['is_return_enabled' => false])->assertOk();
        $this->assertNull($this->player->fresh()->return_consent_at);
    }
}
