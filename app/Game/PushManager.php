<?php

namespace App\Game;

use App\Models\PushMessage;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\ApplePush;
use App\Support\Language;
use App\Support\Universe;
use App\Support\WebPush;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The push messages for phones and computers. A season writes its own messages,
 * but the devices always belong to the account in the main game.
 */
class PushManager
{
    /**
     * What a player can choose, with the images and if it is on by default.
     */
    const TYPES = [
        'attack' => ['news-battle', true],
        'battle' => ['log-story', true],
        'message' => ['push-message', true],
        'research' => ['technology-fieldwork', true],
        'build' => ['push-build', true],
        'market' => ['news-market', true],
        'offer' => ['contract-delivery', false],
        'daily' => ['daily-shield', true],
        'event' => ['titan', true],
        'return' => ['invite-gift', false],
    ];

    const MAX_ATTEMPTS = 3;

    const MAX_FAILURES = 10;

    const MAX_DEVICES = 10;

    /**
     * A warning is useless when the battle is over.
     */
    const TTL_ATTACK = 7200;

    const TTL = 86400;

    /**
     * The cronjob has more to do.
     */
    const MAX_SECONDS = 20;

    public function __construct(protected WebPush $webPush)
    {
    }

    /**
     * @return array
     */
    public static function defaultTypes()
    {
        return array_keys(array_filter(static::TYPES, fn ($type) => $type[1]));
    }

    /**
     * Put a message into the queue. The devices are read when it is sent.
     */
    public function notify(?User $user, $type, $title, $text = '')
    {
        $title = Language::for($user, $title);
        $text = Language::for($user, $text);

        if ($user) {
            app(AwayManager::class)->log($user, $type, $title, $text);
        }

        if (! $user || $user->is_bot || ! config('game.push.is_enabled')) {
            return;
        }

        PushMessage::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => mb_substr($title, 0, 200),
            'text' => mb_substr($text, 0, 500),
        ]);
    }

    /**
     * Tell both sides about the end of a battle.
     */
    public function battle(?User $user, $isAttacker, $isWon, $isScout, $name)
    {
        $key = $isScout ? ($isAttacker ? 'scout' : 'scouted') : ($isWon ? 'won' : 'lost');

        $this->notify($user, 'battle', trans("messages.push.battle.{$key}", ['name' => $name]), trans('messages.push.battle.text'));
    }

    /**
     * Get the players who want these messages.
     *
     * @return array
     */
    public function wantedBy($type)
    {
        return ! config('game.push.is_enabled') ? [] : Universe::inMain(
            fn () => PushSubscription::where('types', 'like', "%\"{$type}\"%")->distinct()->pluck('user_id')->all()
        );
    }

    /**
     * Save the device of the player.
     *
     * @return PushSubscription
     */
    public function subscribe(User $user, $endpoint, $publicKey, $authToken, array $types)
    {
        $subscription = PushSubscription::updateOrCreate(['hash' => hash('sha256', $endpoint)], [
            'user_id' => $user->id,
            'endpoint' => $endpoint,
            'public_key' => $publicKey,
            'auth_token' => $authToken,
            'types' => array_values(array_unique($types)),
            'failures' => 0,
        ]);

        // The browser forgets old addresses without telling it.
        $subscription->touch();
        $ids = PushSubscription::where('user_id', $user->id)
            ->whereKeyNot($subscription->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->pluck('id')
            ->slice(static::MAX_DEVICES - 1);
        PushSubscription::whereKey($ids->all())->delete();

        return $subscription;
    }

    /**
     * Remove the device of the player.
     */
    public function unsubscribe(User $user, $endpoint)
    {
        PushSubscription::where('user_id', $user->id)->where('hash', hash('sha256', $endpoint))->delete();
    }

    /**
     * Send a message to one device immediately.
     *
     * @return int the status of the push service
     */
    public function test(PushSubscription $subscription)
    {
        $status = $this->send($subscription, $this->payload(
            'test', trans('messages.push.test_title'), trans('messages.push.test_text'), 'push-alert'
        ), true, 600);

        if (in_array($status, [404, 410], true)) {
            $subscription->delete();
        }

        return $status;
    }

    /**
     * Send the waiting messages.
     *
     * @return int
     */
    public function run($limit = 1000)
    {
        // The next cronjob must not send the same messages.
        return Cache::lock('push-messages', 300)->get(function () use ($limit) {
            PushMessage::where('created_at', '<', Carbon::now()->subSeconds(static::TTL))
                ->orWhere(fn ($query) => $query->where('type', 'attack')->where('created_at', '<', Carbon::now()->subSeconds(static::TTL_ATTACK)))
                ->delete();

            if (! config('game.push.is_enabled')) {
                PushMessage::query()->delete();

                return 0;
            }

            // The warnings are the most important ones.
            $messages = PushMessage::orderByRaw("CASE WHEN type = 'attack' THEN 0 ELSE 1 END")->orderBy('id')->limit($limit)->get();

            if ($messages->isEmpty()) {
                return 0;
            }

            $devices = $this->devices($messages->pluck('user_id')->unique()->values()->all());
            $stopAt = microtime(true) + static::MAX_SECONDS;
            $results = [];
            $count = 0;

            foreach ($messages->groupBy(fn ($message) => "{$message->user_id}-{$message->type}") as $group) {
                if (microtime(true) > $stopAt) {
                    break;
                }

                $count += $this->sendGroup($group, $devices->get($group[0]->user_id, collect()), $results);
            }

            $this->saveResults($results);

            return $count;
        }) ?: 0;
    }

    /**
     * Send all messages of the same type as one, because many finished
     * buildings must not ring many times.
     *
     * @return int
     */
    protected function sendGroup(Collection $group, Collection $devices, array &$results)
    {
        $type = $group[0]->type;
        $isAttack = $type === 'attack';
        $payload = $this->groupPayload($group);
        $sent = 0;
        $isWaiting = false;

        foreach ($devices as $device) {
            if (! in_array($type, $device->types, true) || ($results[$device->id] ?? null) === false) {
                continue;
            }

            $status = $this->send($device, $payload, $isAttack, $isAttack ? static::TTL_ATTACK : static::TTL, $this->tag($type));

            if ($status >= 200 && $status < 300) {
                $sent++;
                $results[$device->id] = true;
            } elseif (in_array($status, [404, 410], true)) {
                // The player has removed the app or the permission.
                $results[$device->id] = false;
            } else {
                $isWaiting = $isWaiting || $status === 0 || $status === 429 || $status >= 500;
                $results[$device->id] ??= $status;
            }
        }

        $query = PushMessage::whereKey($group->pluck('id')->all());

        if (! $sent && $isWaiting && $group->max('attempts') + 1 < static::MAX_ATTEMPTS) {
            $query->increment('attempts');
        } else {
            $query->delete();
        }

        return $sent;
    }

    /**
     * @return int
     */
    protected function send(PushSubscription $device, $payload, $isUrgent, $ttl, $topic = null)
    {
        if (ApplePush::isAddress($device->endpoint)) {
            return app(ApplePush::class)->send($device->endpoint, $payload, $isUrgent, $ttl, $topic);
        }

        return $this->webPush->send($device->endpoint, $device->public_key, $device->auth_token, $payload, $isUrgent, $ttl, $topic);
    }

    /**
     * Get the devices by player.
     *
     * @return Collection
     */
    protected function devices(array $userIds)
    {
        return Universe::inMain(fn () => PushSubscription::whereIn('user_id', $userIds)
            ->whereIn('user_id', User::where('is_enabled', true)->select('id'))
            ->orderBy('id')
            ->get()
            ->groupBy('user_id'));
    }

    /**
     * Remember which devices do not exist anymore.
     */
    protected function saveResults(array $results)
    {
        Universe::inMain(function () use ($results) {
            $ids = fn ($callback) => array_keys(array_filter($results, $callback));

            PushSubscription::whereKey($ids(fn ($result) => $result === false))->delete();
            PushSubscription::whereKey($ids(fn ($result) => $result === true))->where('failures', '>', 0)->update(['failures' => 0]);

            // A broken line is not the fault of the device.
            $failed = $ids(fn ($result) => is_int($result) && $result >= 400 && $result < 500 && $result !== 429);
            PushSubscription::whereKey($failed)->where('failures', '>=', static::MAX_FAILURES - 1)->delete();
            PushSubscription::whereKey($failed)->increment('failures');
        });
    }

    /**
     * @return string
     */
    protected function groupPayload(Collection $group)
    {
        $message = $group->last();
        $title = $message->title;
        $text = $message->text;

        if ($group->count() > 1) {
            $title = trans("messages.push.many.{$message->type}", ['count' => $group->count()]);
            $text = $group->pluck('title')->reverse()->unique()->take(4)->implode("\n");
        }

        return $this->payload($message->type, $title, $text, static::TYPES[$message->type][0]);
    }

    /**
     * @return string
     */
    protected function payload($type, $title, $text, $image)
    {
        return json_encode([
            'title' => Universe::isSeason() ? trans('messages.push.season', ['title' => $title]) : $title,
            'text' => mb_substr($text, 0, 600),
            'tag' => $this->tag($type),
            'image' => NewsManager::image($image),
            'is_urgent' => $type === 'attack',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * A newer message replaces the old one on the device.
     *
     * @return string
     */
    protected function tag($type)
    {
        return (Universe::isSeason() ? 'season-' : 'galaxy-').$type;
    }
}
