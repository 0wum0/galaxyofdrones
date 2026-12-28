<?php

namespace App\Listeners;

use App\Events\PlanetUpdated;
use App\Events\UserUpdated;
use App\Models\Planet;
use App\Models\User;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Notifications\Events\NotificationSent;

/**
 * Increments the version of the changed users and planets. The browser polls
 * these versions and only reloads the data when they are different. They are
 * stored in the database, so a new version is visible exactly when the
 * transaction with the changed data is committed.
 */
class SyncVersionSubscriber
{
    /**
     * Handle the planet updated event.
     */
    public function planetUpdated(PlanetUpdated $event)
    {
        Planet::whereKey($event->planetId)->toBase()->increment('sync_version');
    }

    /**
     * Handle the user updated event.
     */
    public function userUpdated(UserUpdated $event)
    {
        User::whereKey($event->userId)->toBase()->increment('sync_version');
    }

    /**
     * Handle the notification sent event.
     */
    public function notificationSent(NotificationSent $event)
    {
        if ($event->channel === 'database' && $event->notifiable instanceof User) {
            User::whereKey($event->notifiable->id)->toBase()->increment('sync_version');
        }
    }

    /**
     * Register the listeners.
     */
    public function subscribe(Dispatcher $events)
    {
        $events->listen(PlanetUpdated::class, [static::class, 'planetUpdated']);
        $events->listen(UserUpdated::class, [static::class, 'userUpdated']);
        $events->listen(NotificationSent::class, [static::class, 'notificationSent']);
    }
}
