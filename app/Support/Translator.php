<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Translation\Translator as BaseTranslator;

/**
 * Remembers which texts were translated, so that a finished text can be
 * converted to the language of another player. A cronjob or another player
 * writes most of the messages, they do not speak the language of the reader.
 */
class Translator extends BaseTranslator
{
    const LIMIT = 1500;

    /**
     * Bigger parts of a file are only read by the pages.
     */
    const MAX_LIST = 60;

    /**
     * Shorter texts are only converted if they stand alone.
     */
    const MIN_PART = 4;

    /**
     * A number with separators, but not a date.
     */
    const NUMBER = '/(?<![\d.,])\d{1,3}(?:([.,]|\x{00a0})\d{3})(?:\1\d{3})*(?![\d]|[.,]\d)/u';

    /**
     * Only these values consist of several texts, all others can be names.
     */
    const LIST = '/\n|, |: |^[\d.,\x{00a0}]+ /u';

    /**
     * text: [key, values, count, language]
     */
    protected $lines = [];

    /**
     * {@inheritdoc}
     */
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);

        if ($locale === null || $locale === $this->locale) {
            if (is_string($line)) {
                $this->remember($line, $key, $replace);
            } elseif (is_array($line) && count($texts = Arr::dot($line)) <= static::MAX_LIST) {
                foreach ($texts as $name => $text) {
                    $this->remember($text, "{$key}.{$name}", $replace);
                }
            }
        }

        return $line;
    }

    /**
     * {@inheritdoc}
     */
    public function choice($key, $number, array $replace = [], $locale = null)
    {
        $line = parent::choice($key, $number, $replace, $locale);

        if ($locale === null || $locale === $this->locale) {
            $this->remember($line, $key, $replace, is_countable($number) ? count($number) : $number);
        }

        return $line;
    }

    /**
     * Get a text in another language, also if it consists of several ones.
     *
     * @return string
     */
    public function convert($text, $locale, $hasParts = true)
    {
        if (isset($this->lines[$text])) {
            return $this->render($text, $locale);
        }

        if ($locale === $this->locale || ! is_string($text) || $text === '') {
            return $text;
        }

        $parts = [];

        foreach ($hasParts ? $this->lines : [] as $line => $value) {
            if (mb_strlen($line) >= static::MIN_PART && str_contains($text, (string) $line)) {
                $parts[$line] = $this->render((string) $line, $locale);
            }
        }

        return $this->numbers($parts ? strtr($text, $parts) : $text, $locale);
    }

    protected function render($text, $locale)
    {
        [$key, $replace, $number, $current] = $this->lines[$text];

        if ($current === $locale) {
            return $text;
        }

        // A name which contains itself would never end.
        $replace = array_map(
            fn ($value) => is_string($value) && $value !== $text
                ? $this->convert($value, $locale, preg_match(static::LIST, $value)) : $value,
            $replace
        );

        $line = $number === null
            ? parent::get($key, $replace, $locale)
            : Language::in($locale, fn () => parent::choice($key, $number, $replace, $locale));

        return is_string($line) ? $line : $text;
    }

    /**
     * @return string
     */
    protected function numbers($text, $locale)
    {
        $separator = Language::ALL[$locale][1] ?? ',';
        $current = Language::ALL[$this->locale][1] ?? ',';

        return preg_replace_callback(static::NUMBER, fn ($match) => $match[1] === $current
            ? str_replace($current, $separator, $match[0]) : $match[0], $text);
    }

    protected function remember($line, $key, array $replace, $number = null)
    {
        if (! is_string($line) || $line === '') {
            return;
        }

        // The latest one counts.
        unset($this->lines[$line]);
        $this->lines[$line] = [$key, $replace, $number, $this->locale];

        if (count($this->lines) > static::LIMIT * 2) {
            $this->lines = array_slice($this->lines, -static::LIMIT, null, true);
        }
    }
}
