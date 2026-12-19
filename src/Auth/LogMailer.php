<?php

declare(strict_types=1);

namespace OwnPass\Auth;

/**
 * Used when no mail server is configured. It logs who got which subject and never the body, because the body holds
 * activation codes and invitation links, and a log is not a safe place for those.
 */
final class LogMailer implements Mailer
{
    /** @var \Closure(string): mixed */
    private readonly \Closure $log;

    /** @param (callable(string): mixed)|null $log */
    public function __construct(?callable $log = null)
    {
        $this->log = ($log ?? static fn (string $line) => error_log($line))(...);
    }

    public function send(string $to, string $subject, string $body, ?string $code = null, ?MailLink $link = null): void
    {
        ($this->log)(sprintf('[mail] not sent, no MAIL_DSN is set: to=%s subject=%s', $to, $subject));
    }
}
