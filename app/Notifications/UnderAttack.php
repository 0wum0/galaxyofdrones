<?php

namespace App\Notifications;

use App\Mail\Letter;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class UnderAttack extends Notification
{
    use Queueable;

    /**
     * Get the notification's delivery channels.
     *
     * @param \App\Models\User $notifiable
     *
     * @return array
     */
    public function via($notifiable)
    {
        return $notifiable->hasVerifiedEmail() && $notifiable->is_notification_enabled
            ? ['mail']
            : [];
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
        return Letter::message(trans('messages.letter.attack_subject'), [
            'image' => 'mail-attack',
            'kicker' => trans('messages.letter.kicker'),
            'title' => trans('messages.letter.attack_title', ['name' => $notifiable->username]),
            'lines' => [trans('messages.letter.attack_text')],
            'boxes' => [['fairness-protection', trans('messages.letter.attack_tip'), trans('messages.letter.attack_tip_text')]],
            'button' => [trans('messages.letter.attack_button'), route('home')],
            'notes' => [trans('messages.letter.settings')],
        ]);
    }
}
