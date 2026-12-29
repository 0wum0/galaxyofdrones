<?php

namespace App\Notifications;

use App\Game\MailboxManager;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Mime\Email;

/**
 * The email for the players who have been away and who wanted to get it.
 */
class ReturnReminder extends Notification
{
    /**
     * Constructor.
     */
    public function __construct(protected $stage, protected array $values)
    {
    }

    /**
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
    }

    /**
     * @return MailMessage
     */
    public function toMail($notifiable)
    {
        // The link works without a login and as long as the account exists.
        $url = URL::signedRoute('return_stop', ['user' => $notifiable->id]);

        return (new MailMessage())
            ->subject(trans("messages.return.mail.subject_{$this->stage}", $this->values))
            ->markdown('emails.return', [
                'values' => $this->values,
                'stage' => $this->stage,
                'messageCount' => array_sum(app(MailboxManager::class)->counts($notifiable)),
                'url' => $url,
            ])
            ->withSymfonyMessage(function (Email $message) use ($url) {
                // Mail programs show their own button for it.
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$url}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }
}
