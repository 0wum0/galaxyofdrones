<?php

namespace App\Mail;

use App\Game\NewsManager;
use Illuminate\Mail\Mailable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Every email of the game has the same design: a picture, a heading, short
 * texts, some boxes and a button.
 */
class Letter extends Mailable
{
    const VIEW = 'emails.letter';

    /**
     * Constructor.
     *
     * @param array $data {
     *     image: the picture at the top,
     *     kicker: the small line above the heading,
     *     title: the heading,
     *     lines: the texts,
     *     boxes: [[picture or null, title, text]],
     *     button: [text, url],
     *     outro: the texts below the button,
     *     notes: the small texts at the end
     * }
     */
    public function __construct($subject, array $data)
    {
        $this->subject($subject)->markdown(static::VIEW, static::data($data));
    }

    /**
     * Get the same for a notification.
     *
     * @return MailMessage
     */
    public static function message($subject, array $data)
    {
        return (new MailMessage())->subject($subject)->markdown(static::VIEW, static::data($data));
    }

    /**
     * Get the picture for the top. The ones for the mails fade into the color
     * of the background.
     *
     * @return string
     */
    public static function image($name)
    {
        return is_file(public_path("images/mail/{$name}.jpg"))
            ? asset("images/mail/{$name}.jpg")
            : NewsManager::image($name);
    }

    /**
     * Get a text of a player or a language with links and line breaks. An empty
     * line would end the block in Markdown.
     *
     * @return string
     */
    public static function format($text)
    {
        return preg_replace(
            ['/\bhttps?:\/\/[^\s<]+[^\s<.,)]/', '/\s*\R\s*/u'],
            ['<a href="$0">$0</a>', '<br>'],
            e(trim($text))
        );
    }

    protected static function data(array $data)
    {
        return $data + [
            'image' => 'mail-message', 'kicker' => null, 'lines' => [], 'boxes' => [],
            'button' => null, 'outro' => [], 'notes' => [],
        ];
    }
}
