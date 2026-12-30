<?php

namespace App\Support;

/**
 * The app for iPhone and iPad. It is the same as the one for Android, but the
 * view of Apple only gets files from the app with an own address.
 */
class AppleApp
{
    /**
     * The app finds its own files there.
     */
    const FILES = 'galaxy://site/';

    /**
     * A page on https only accepts pictures and films from there. The styles,
     * fonts, scripts and voices still come from the website.
     */
    const FOLDERS = ['images', 'videos'];

    /**
     * Is it our app from the App Store?
     *
     * @return bool
     */
    public static function isRequest()
    {
        return AndroidApp::isRequest() && str_contains((string) request()->userAgent(), ' AppStore');
    }

    /**
     * Can Apple know the app already?
     *
     * @return bool
     */
    public static function isReady()
    {
        return (bool) preg_match('/^[A-Z0-9]{10}$/D', (string) config('game.apple.team'));
    }

    /**
     * Get the page in the App Store.
     *
     * @return string|null
     */
    public static function url()
    {
        $id = (string) config('game.apple.app_id');

        return preg_match('/^\d{6,15}$/D', $id) ? "https://apps.apple.com/app/id{$id}" : null;
    }

    /**
     * Use the files of the app instead of the website. The text can be HTML or
     * JSON, and JSON inside of HTML has more backslashes.
     *
     * @return string
     */
    public static function useFiles($text)
    {
        $hosts = implode('|', array_unique(array_map(
            fn ($url) => preg_quote((string) preg_replace('~^https?://~', '', rtrim($url, '/')), '~'),
            [config('app.url'), request()->getSchemeAndHttpHost()]
        )));

        // The styles need other addresses for their pictures.
        $text = preg_replace('~/css/(?=app\.css)~', '/apple/', $text) ?? $text;

        return preg_replace(
            '~(?:https?:(\\\\*/)\1(?:'.$hosts.')|(?<=["\'(])|(?<=&quot;)|(?<=&\#039;)|(?<=\\\\u0022))(\\\\*/)('.implode('|', static::FOLDERS).')(?=\2[\w.-]|["\'&])~',
            'galaxy:$2$2site$2$3',
            $text
        ) ?? $text;
    }

    /**
     * Get the styles with the pictures of the app.
     *
     * @return string
     */
    public static function styles()
    {
        return preg_replace('~(url\(["\']?)\.\./images/~', '$1'.static::FILES.'images/', file_get_contents(public_path('css/app.css')));
    }
}
