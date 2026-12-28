<?php

namespace App\Notifications\Channels;

use App\Game\PushManager;
use Illuminate\Notifications\Notification;

class PushChannel
{
    /**
     * Put the notification into the queue for the devices of the player.
     */
    public function send($notifiable, Notification $notification)
    {
        if ($push = $notification->toPush($notifiable)) {
            app(PushManager::class)->notify($notifiable, ...$push);
        }
    }
}
