<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * The languages of the game. Every player has an own one.
 */
class Language
{
    const COOKIE = 'language';

    /**
     * language: [name, thousands separator, decimal separator, language with region]
     */
    const ALL = [
        'de' => ['Deutsch', '.', ',', 'de-DE'],
        'en' => ['English', ',', '.', 'en-US'],
        'tr' => ['Türkçe', '.', ',', 'tr-TR'],
        'es' => ['Español', '.', ',', 'es-ES'],
        'fr' => ['Français', "\u{00a0}", ',', 'fr-FR'],
        'pl' => ['Polski', "\u{00a0}", ',', 'pl-PL'],
    ];

    /**
     * Get the languages with all texts, the default one is the first.
     *
     * @return array
     */
    public static function names()
    {
        static $names;

        $names ??= array_map(
            fn ($language) => $language[0],
            array_filter(static::ALL, fn ($key) => is_file(lang_path("{$key}/messages.php")), ARRAY_FILTER_USE_KEY)
        );

        return [static::default() => $names[static::default()] ?? ''] + $names;
    }

    /**
     * @return bool
     */
    public static function has($locale)
    {
        return is_string($locale) && isset(static::names()[$locale]);
    }

    /**
     * Get the language of the server. The current one depends on the request.
     *
     * @return string
     */
    public static function default()
    {
        return config('app.default_locale');
    }

    /**
     * Get the language of the current request with its region.
     *
     * @return string
     */
    public static function region()
    {
        return static::ALL[app()->getLocale()][3] ?? 'en-US';
    }

    /**
     * Get the language of a player.
     *
     * @return string
     */
    public static function of(?User $user)
    {
        return $user && static::has($user->locale) ? $user->locale : static::default();
    }

    /**
     * Get the language for a visitor: the chosen one or the one of the browser.
     *
     * @return string
     */
    public static function detect(Request $request)
    {
        $cookie = $request->cookie(static::COOKIE);

        if (static::has($cookie)) {
            return $cookie;
        }

        return $request->headers->has('Accept-Language')
            ? $request->getPreferredLanguage(array_keys(static::names()))
            : static::default();
    }

    /**
     * Save the language of a player, also for the season.
     */
    public static function save(User $user, $locale)
    {
        $save = fn () => User::whereKey($user->id)->toBase()->update(['locale' => $locale]);

        $save();

        if (Universe::isSeason()) {
            Universe::inMain($save);
        }

        $user->forceFill(['locale' => $locale])->syncOriginalAttribute('locale');
    }

    /**
     * Do something in another language.
     *
     * @return mixed
     */
    public static function in($locale, callable $callback)
    {
        $current = app()->getLocale();

        if ($current === $locale) {
            return $callback();
        }

        app()->setLocale($locale);

        try {
            return $callback();
        } finally {
            app()->setLocale($current);
        }
    }

    /**
     * Get a text of the game in the language of the player who reads it.
     *
     * @return string
     */
    public static function for(?User $user, $text)
    {
        return $user && is_string($text) ? app('translator')->convert($text, static::of($user)) : $text;
    }

    /**
     * Format a number in the current language.
     *
     * @return string
     */
    public static function number($value, $decimals = 0)
    {
        [, $thousands, $point] = static::ALL[app()->getLocale()] ?? static::ALL['en'];

        return number_format((float) $value, $decimals, $point, $thousands);
    }
}
