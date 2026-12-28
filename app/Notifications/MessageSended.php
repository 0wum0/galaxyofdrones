<?php

namespace App\Notifications;

use App\Models\Message;
use App\Notifications\Channels\PushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Lang;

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
    public function __construct(int $messageId, bool $hasMail = true)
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
        return (new MailMessage())
            ->subject(Lang::get('messages.message.new'))
            ->line(Lang::get('messages.message.description'))
            ->action(Lang::get('messages.play_now'), route('home'))
            ->line(Lang::get('messages.message.read'));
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

        if (! $message || $message->sender_id === $notifiable->id || (! $message->sender_id && ! $this->hasMail)) {
            return null;
        }

        return ['message', $message->sender
            ? trans('messages.push.message', ['name' => $message->sender->username])
            : trans('messages.message.new')];
    }
}
