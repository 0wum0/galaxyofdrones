<?php

namespace App\Support;

/**
 * A link with a text for the messengers. Nothing is sent by the server.
 */
class ShareLink
{
    /**
     * @return array
     */
    public static function make($link, $text)
    {
        $title = setting('title');

        return [
            'link' => $link,
            'title' => $title,
            'text' => $text,
            'whatsapp' => 'https://wa.me/?text='.rawurlencode("{$text} {$link}"),
            'mail' => 'mailto:?subject='.rawurlencode($title).'&body='.rawurlencode("{$text}\n\n{$link}"),
        ];
    }
}
