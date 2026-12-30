<?php

namespace Tests\Feature;

use App\Mail\Letter;
use App\Models\Message;
use App\Models\User;
use App\Notifications\MessageSended;
use App\Notifications\UnderAttack;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Tests\Feature\Admin\AdminTestCase;

class LetterTest extends AdminTestCase
{
    public function testNotifications()
    {
        $mails = [];
        Event::listen(MessageSending::class, function ($event) use (&$mails) {
            $mails[] = $event->message;
        });

        foreach (['de', 'en', 'tr', 'es', 'fr', 'pl'] as $locale) {
            $user = User::factory()->create(['is_enabled' => true, 'locale' => $locale]);
            $sender = User::factory()->create(['is_enabled' => true]);
            $message = Message::create(['sender_id' => $sender->id, 'recipient_id' => $user->id, 'message' => 'x']);

            foreach ([new MessageSended($message->id), new UnderAttack(), new VerifyEmail(), new ResetPassword('geheim')] as $notification) {
                $mails = [];
                $user->notify($notification);

                $this->assertCount(1, $mails);
                $html = $mails[0]->getHtmlBody();
                $text = $mails[0]->getTextBody();

                $this->assertStringContainsString('images/logo.png', $html);
                $this->assertMatchesRegularExpression('/images\/mail\/mail-[a-z]+\.jpg/', $html);
                $this->assertStringContainsString($user->username, $html);
                $this->assertStringContainsString($user->username, $text);
                $this->assertStringNotContainsString('messages.', $mails[0]->getSubject().$text);
                $this->assertStringNotContainsString('<', $text);
            }

            $this->assertStringContainsString('geheim', $html);
            $this->assertStringContainsString('geheim', $text);
        }
    }

    public function testText()
    {
        $html = (new Letter('Test', [
            'title' => 'Von <b>_wir_*',
            'lines' => ["Eins\n\nzwei # drei", 'Siehe https://example.com/a?b=1&c=2.'],
            'boxes' => [['solarion', 'Kiste', '# <script>']],
        ]))->render();

        $this->assertStringContainsString('Von &lt;b&gt;_wir_*', $html);
        $this->assertStringContainsString('Eins<br>zwei # drei', $html);
        $this->assertStringContainsString('href="https://example.com/a?b=1&amp;c=2"', $html);
        $this->assertStringContainsString('# &lt;script&gt;', $html);
    }
}
