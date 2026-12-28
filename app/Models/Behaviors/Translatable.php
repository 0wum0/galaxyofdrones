<?php

namespace App\Models\Behaviors;

trait Translatable
{
    /**
     * The locale.
     *
     * @var string
     */
    protected $locale;

    /**
     * Get the translation.
     *
     * @param string $key
     * @param string $locale
     * @param bool   $fallbackToDefault
     *
     * @return string
     */
    public function translation($key, $locale = null, $fallbackToDefault = true)
    {
        $locale = $locale ?: $this->locale();
        $translations = $this->{$key};

        if (! empty($translations[$locale])) {
            return $translations[$locale];
        }

        if ($fallbackToDefault) {
            $default = $translations[$this->fallbackLocale()] ?? null;

            if (! empty($default)) {
                return $this->translateDefault($default, $locale);
            }
        }
    }

    /**
     * Set the translation.
     *
     * @param string $key
     * @param string $value
     * @param string $locale
     *
     * @return static
     */
    public function setTranslation($key, $value, $locale = null)
    {
        $locale = $locale ?: $this->locale();
        $translations = $this->{$key};

        if (! array_key_exists($locale, $translations) || $translations[$locale] != $value) {
            $this->{$key} = array_merge($translations, [
                $locale => $value,
            ]);
        }

        return $this;
    }

    /**
     * Translate the default text with the "resources/lang/{locale}.json" file.
     *
     * @param mixed  $text
     * @param string $locale
     *
     * @return mixed
     */
    protected function translateDefault($text, $locale)
    {
        if (! is_string($text)) {
            return $text;
        }

        $translated = app('translator')->get($text, [], $locale);

        // A text like "messages" matches a whole language file.
        return is_string($translated) ? $translated : $text;
    }

    /**
     * Get the locale.
     *
     * @return string
     */
    public function locale()
    {
        return $this->locale ?: config('app.locale');
    }

    /**
     * Set the locale.
     *
     * @param $locale
     *
     * @return static
     */
    public function setLocale($locale)
    {
        $this->locale = $locale;

        return $this;
    }

    /**
     * Set the fallback locale.
     *
     * @return static
     */
    public function setFallbackLocale()
    {
        $this->locale = $this->fallbackLocale();

        return $this;
    }

    /**
     * Get the fallback locale.
     *
     * @return string
     */
    public function fallbackLocale()
    {
        return config('app.fallback_locale');
    }
}
