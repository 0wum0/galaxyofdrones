<?php

namespace Tests\Unit\Support;

use App\Mail\PhpMailTransport;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class PhpMailTransportTest extends TestCase
{
    public function testMailerIsRegistered()
    {
        $this->assertInstanceOf(PhpMailTransport::class, Mail::mailer('phpmail')->getSymfonyTransport());
    }

    public function testSend()
    {
        $transport = $this->transport(true);
        $transport->send((new Email())->from(new Address('info@example.com', 'Spiel'))->to('a@example.com')->bcc('geheim@example.com')
            ->subject('Grüße vom langen Betreff, der über mehrere Zeilen der Kopfdaten gefaltet werden muss')->html('<p>Hallo</p>')->text('Hallo'));

        $this->assertCount(2, $transport->mails);
        [$to, $subject, $body, $headers, $parameters] = $transport->mails[0];

        $this->assertSame('a@example.com', $to);
        $this->assertStringStartsWith('Grüße vom langen', iconv_mime_decode($subject, 0, 'UTF-8'));
        $this->assertStringNotContainsString('Subject:', $headers);
        $this->assertStringNotContainsString('geheim@example.com', $headers);
        $this->assertStringContainsString('From: Spiel <info@example.com>', $headers);
        $this->assertStringContainsString('Hallo', $body);
        $this->assertSame('-finfo@example.com', $parameters);
    }

    public function testFailure()
    {
        $this->expectException(TransportException::class);

        $this->transport(false)->send((new Email())->from('info@example.com')->to('a@example.com')->text('Hallo'));
    }

    protected function transport($result)
    {
        return new class($result) extends PhpMailTransport {
            public $mails = [];

            public function __construct(protected $result)
            {
                parent::__construct();
            }

            protected function mail($to, $subject, $body, $headers, $parameters)
            {
                $this->mails[] = func_get_args();

                return $this->result;
            }
        };
    }
}
