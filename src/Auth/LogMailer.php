<?php

declare(strict_types=1);

namespace OwnPass\Auth;

/** Development mailer: writes the message to the error log. Replace it with a real one for production. */
final class LogMailer implements Mailer
{
    public function send(string $to, string $subject, string $body): void
    {
        error_log(sprintf("[mail] to=%s subject=%s\n%s", $to, $subject, $body));
    }
}
