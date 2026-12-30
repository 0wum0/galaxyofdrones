<?php

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Throwable;

/**
 * The part of the configuration which is changed in the admin panel. It is a
 * file, so it works without a further query and also for the cronjob.
 */
class GameConfig
{
    /**
     * The encrypted keys.
     *
     * @var array
     */
    const SECRETS = ['mail.mailers.smtp.password', 'game.news.discord_url', 'game.story.api_key', 'game.story.groq_key', 'game.story.cloudflare_key', 'game.story.openrouter_key', 'game.shop.stripe_secret', 'game.shop.stripe_webhook_secret', 'game.shop.paypal_secret', 'game.play.service_account', 'game.apple.push_key'];

    /**
     * The allowed keys which are not a rule of the game.
     *
     * @var array
     */
    const KEYS = [
        'app.speed',
        'app.sync_interval',
        'app.url',
        'auth.verify_email',
        'mail.default',
        'mail.from.address',
        'mail.from.name',
        'mail.mailers.smtp.host',
        'mail.mailers.smtp.port',
        'mail.mailers.smtp.username',
        'mail.mailers.smtp.password',
        'mail.mailers.smtp.require_tls',
    ];

    /**
     * Override the configuration.
     */
    public static function apply()
    {
        foreach (static::read() as $key => $value) {
            if (! static::isAllowed($key)) {
                continue;
            }

            if (in_array($key, static::SECRETS, true)) {
                try {
                    $value = Crypt::decryptString($value);
                } catch (Throwable $e) {
                    continue;
                }
            }

            config()->set($key, $value);
        }
    }

    /**
     * Save the values and use them immediately.
     */
    public static function save(array $values)
    {
        $file = config('game.config_file');
        $lock = fopen("{$file}.lock", 'c');

        if (! $lock || ! flock($lock, LOCK_EX)) {
            throw new RuntimeException('The configuration file is locked.');
        }

        $data = static::read();

        foreach ($values as $key => $value) {
            if (static::isAllowed($key)) {
                $data[$key] = in_array($key, static::SECRETS, true)
                    ? Crypt::encryptString((string) $value)
                    : $value;
            }
        }

        $temp = $file.'.'.bin2hex(random_bytes(6));
        $content = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        if (file_put_contents($temp, $content) !== strlen($content) || ! chmod($temp, 0600) || ! rename($temp, $file)) {
            @unlink($temp);

            throw new RuntimeException('The configuration file is not writable.');
        }

        flock($lock, LOCK_UN);

        static::apply();
    }

    /**
     * Read the file.
     *
     * @return array
     */
    protected static function read()
    {
        $file = config('game.config_file');

        if (! $file || ! is_file($file)) {
            return [];
        }

        return json_decode((string) file_get_contents($file), true) ?: [];
    }

    /**
     * Is the key allowed?
     *
     * @return bool
     */
    protected static function isAllowed($key)
    {
        return in_array($key, static::KEYS, true)
            || preg_match('/^game\.(user|planet|movement|upgrade|shield|mission|expedition|bot|task|alliance|enemy|market|event|technology|news|fairness|contract|convoy|sensor|discovery|megastructure|moon|invasion|council|design|espionage|season|story|push|legal|backup|referral|share|statistic|forecast|vacation|campaign|war|speedup|ads|shop|android|play|apple)\.[a-z_]+$/', $key);
    }
}
