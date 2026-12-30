<?php

namespace App\Notifications;

use App\Mail\Letter;
use App\Models\Message;
use App\Notifications\Channels\PushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MessageSended extends Notification
{
    use Queueable;

    /**
     * The message id.
     *
     * @var int
     */
    protected $messageId;

    /**
     * Can the player get it by email, too?
     *
     * @var bool
     */
    protected $hasMail;

    /**
     * Constructor.
     */
    public function __construct(int $messageId, bool $hasMail = true, protected ?bool $hasPush = null)
    {
        $this->hasMail = $hasMail;
        $this->messageId = $messageId;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param \App\Models\User $notifiable
     *
     * @return array
     */
    public function via($notifiable)
    {
        $via = ['database', 'broadcast', PushChannel::class];

        if ($this->hasMail && $notifiable->hasVerifiedEmail() && $notifiable->is_notification_enabled) {
            return array_merge($via, [
                'mail',
            ]);
        }

        return $via;
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param mixed $notifiable
     *
     * @return MailMessage
     */
    public function toMail($notifiable)
    {
        $sender = Message::with('sender')->find($this->messageId)?->sender;
        $title = trans('messages.letter.message_title', ['name' => $notifiable->username]);

        return Letter::message($title, [
            'image' => 'mail-message',
            'kicker' => trans('messages.letter.kicker'),
            'title' => $title,
            'lines' => [
                $sender ? trans('messages.letter.message_from', ['sender' => $sender->username]) : trans('messages.message.description'),
                trans('messages.message.read'),
            ],
            'button' => [trans('messages.play_now'), route('home')],
            'notes' => [trans('messages.letter.settings')],
        ]);
    }

    /**
     * Get the array representation of the notification.
     *
     * @param mixed $notifiable
     *
     * @return array
     */
    public function toArray($notifiable)
    {
        return [
            'message_id' => $this->messageId,
        ];
    }

    /**
     * Get the push message. The reports of the game have their own ones and
     * the text is not shown on the locked screen.
     *
     * @param mixed $notifiable
     *
     * @return array|null
     */
    public function toPush($notifiable)
    {
        $message = Message::with('sender')->find($this->messageId);

        if (! $message || $message->sender_id === $notifiable->id || (! $message->sender_id && ! ($this->hasPush ?? $this->hasMail))) {
            return null;
        }

        return ['message', $message->sender
            ? trans('messages.push.message', ['name' => $message->sender->username])
            : trans('messages.message.new')];
    }
}
