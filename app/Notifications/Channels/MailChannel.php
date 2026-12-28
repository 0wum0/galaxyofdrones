<?php

namespace App\Notifications\Channels;

use Illuminate\Notifications\Channels\MailChannel as BaseMailChannel;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * The mails are sent synchronously, often inside of a game transaction. An
 * unreachable mail server must not roll back a battle or a registration.
 */
class MailChannel extends BaseMailChannel
{
    /**
     * {@inheritdoc}
     */
    public function send($notifiable, Notification $notification)
    {
        try {
            return parent::send($notifiable, $notification);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
