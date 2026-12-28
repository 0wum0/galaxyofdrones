<?php

namespace App\Mail;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Sends the mails with the "mail" function of PHP. It works on a webhosting
 * where no process can be started and no mailbox is configured.
 */
class PhpMailTransport extends AbstractTransport
{
    /**
     * {@inheritdoc}
     */
    public function __toString(): string
    {
        return 'phpmail';
    }

    /**
     * {@inheritdoc}
     */
    protected function doSend(SentMessage $message): void
    {
        if (! function_exists('mail')) {
            throw new TransportException('Die PHP-Funktion „mail“ ist auf diesem Server abgeschaltet.');
        }

        [$head, $body] = explode("\r\n\r\n", $message->toString(), 2) + ['', ''];

        $headers = [];
        $subject = '';

        // A folded header continues with a space in the next line.
        foreach (preg_split('/\r\n(?![ \t])/', $head) as $header) {
            [$name, $value] = explode(':', $header, 2) + ['', ''];

            if (strcasecmp($name, 'Subject') === 0) {
                $subject = trim($value);
            } elseif (! in_array(strtolower($name), ['to', 'cc', 'bcc'], true)) {
                $headers[] = $header;
            }
        }

        $sender = $message->getEnvelope()->getSender()->getEncodedAddress();

        // The address becomes a part of a shell command.
        $parameters = preg_match('/^[A-Za-z0-9._+\-]+@[A-Za-z0-9.\-]+$/', $sender) ? "-f{$sender}" : '';

        foreach ($message->getEnvelope()->getRecipients() as $recipient) {
            if (! $this->mail($recipient->getEncodedAddress(), $subject, $body, implode("\r\n", $headers), $parameters)) {
                throw new TransportException('Der Server hat die E-Mail nicht angenommen. Bitte prüfe die Absenderadresse.');
            }
        }
    }

    /**
     * Call the function of PHP.
     *
     * @return bool
     */
    protected function mail($to, $subject, $body, $headers, $parameters)
    {
        return @mail($to, $subject, $body, $headers, $parameters);
    }
}
