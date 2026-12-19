<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

/**
 * Sends mail through any transport Symfony Mailer supports (SMTP with TLS and login, for one). Every message has a
 * plain text part and a styled HTML part, with the logo embedded so it shows without loading anything from a server.
 */
final class SmtpMailer implements Mailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly string $from,
        private readonly string $logoPath = __DIR__ . '/../../resources/mail/logo.png',
    ) {
    }

    public function send(string $to, string $subject, string $body, ?string $code = null, ?MailLink $link = null): void
    {
        $email = (new Email())->from($this->from)->to($to)->subject($subject)->text($body);
        $email->embedFromPath($this->logoPath, 'logo', 'image/png');

        $this->mailer->send($email->html(MailTemplate::render($subject, $body, $code, $link, 'cid:logo')));
    }
}
