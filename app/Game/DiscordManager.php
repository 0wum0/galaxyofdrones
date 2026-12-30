<?php

namespace App\Game;

use App\Models\DiscordMessage;
use App\Models\User;
use App\Support\Language;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The messages for the channels of Discord.
 */
class DiscordManager
{
    /**
     * Only the real addresses of Discord are called.
     */
    const PATTERN = '#^https://(?:discord|discordapp)\.com/api/webhooks/\d{5,25}/[A-Za-z0-9_-]{20,100}$#D';

    /**
     * What a player can choose, with the images.
     */
    const TYPES = [
        'attack' => 'news-battle',
        'research' => 'technology-fieldwork',
        'market' => 'news-market',
        'offer' => 'contract-delivery',
    ];

    const MAX_ATTEMPTS = 5;

    /**
     * Send a message to Discord and to the devices of the player if it is wanted.
     */
    public function notify(?User $user, $type, $title, $text = '')
    {
        // The devices of the player have their own choice.
        app(PushManager::class)->notify($user, $type, $title, $text);

        if (! $user || ! $user->hasDiscord() || ! in_array($type, $user->discord_types ?? [], true)) {
            return;
        }

        $this->write($user, Language::for($user, $title), Language::for($user, $text), static::TYPES[$type]);
    }

    /**
     * Put a message into the queue.
     */
    public function write(?User $user, $title, $text, $image)
    {
        DiscordMessage::create([
            'user_id' => $user?->id,
            'content' => json_encode([
                'title' => $this->escape($title, 120),
                'description' => $this->escape($text, 1000),
                'url' => route('home'),
                'color' => 0x3C84DB,
                'thumbnail' => ['url' => NewsManager::image($image)],
                'timestamp' => Carbon::now()->toIso8601String(),
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        ]);
    }

    /**
     * The names of players and alliances must not create links or formats.
     *
     * @return string
     */
    protected function escape($text, $length)
    {
        return preg_replace('/([\\\\*_~`|<>\[\]()#])/', '\\\\$1', mb_substr($text, 0, $length));
    }

    /**
     * Send the waiting messages.
     *
     * @return int
     */
    public function run($limit = 20)
    {
        // The next cronjob must not send the same messages.
        return Cache::lock('discord-messages', 300)->get(function () use ($limit) {
            DiscordMessage::where('created_at', '<', Carbon::now()->subDay())->delete();

            $blocked = [];
            $count = 0;

            foreach (DiscordMessage::with('user')->orderBy('id')->limit($limit)->get() as $message) {
                $key = (int) $message->user_id;

                if (! in_array($key, $blocked, true)) {
                    if ($this->send($message)) {
                        ++$count;
                    } else {
                        // One wrong address must not slow down the others.
                        $blocked[] = $key;
                    }
                }
            }

            return $count;
        }) ?: 0;
    }

    /**
     * Send the message.
     *
     * @return bool
     */
    protected function send(DiscordMessage $message)
    {
        try {
            $url = $message->user_id ? $message->user->discord_webhook : config('game.news.discord_url');
        } catch (DecryptException $e) {
            // The key of the game has changed.
            $url = null;
        }

        if (! $url || ! preg_match(static::PATTERN, $url)) {
            $message->delete();

            return false;
        }

        try {
            $response = Http::connectTimeout(3)->timeout(5)->withoutRedirecting()->post($url, [
                'username' => mb_substr(str_ireplace(['discord', 'clyde'], '', (string) setting('title')), 0, 80) ?: 'Galaxy',
                'embeds' => [json_decode($message->content, true)],
                // The name of an alliance must not wake up everybody.
                'allowed_mentions' => ['parse' => []],
            ]);

            $status = $response->status();
        } catch (Throwable $e) {
            // The address is a secret, so the error is not written to the log.
            $status = 0;
        }

        if ($status >= 200 && $status < 300) {
            $message->delete();

            return true;
        }

        // The player has removed the webhook on Discord.
        if (in_array($status, [401, 403, 404]) && $message->user_id) {
            $message->user->update(['discord_webhook' => null]);
            DiscordMessage::where('user_id', $message->user_id)->delete();

            return false;
        }

        // Discord asks to wait, that is not the fault of the message.
        if ($status !== 429) {
            $message->attempts + 1 >= static::MAX_ATTEMPTS ? $message->delete() : $message->increment('attempts');
        }

        return false;
    }
}
