<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/** Sends plain text mail through any transport Symfony Mailer supports (SMTP with TLS and login, for one). */
final class SmtpMailer implements Mailer
{
    public function __construct(private readonly MailerInterface $mailer, private readonly string $from)
    {
    }

    public function send(string $to, string $subject, string $body): void
    {
        $this->mailer->send((new Email())->from($this->from)->to($to)->subject($subject)->text($body));
    }
}
