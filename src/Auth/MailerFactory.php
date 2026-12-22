<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Symfony\Component\Mailer\Mailer as SymfonyMailer;
use Symfony\Component\Mailer\Transport;

/** The mailer of the server and its jobs: SMTP when MAIL_DSN is set, otherwise mail is only logged. */
final class MailerFactory
{
    public static function fromEnvironment(): Mailer
    {
        $dsn = (string) getenv('MAIL_DSN');

        return $dsn === ''
            ? new LogMailer()
            : new SmtpMailer(new SymfonyMailer(Transport::fromDsn($dsn)), (string) (getenv('MAIL_FROM') ?: 'OwnPass <no-reply@localhost>'));
    }
}
