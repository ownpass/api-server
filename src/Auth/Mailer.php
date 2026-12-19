<?php

declare(strict_types=1);

namespace OwnPass\Auth;

interface Mailer
{
    /**
     * `$body` is the whole message as plain text and always makes sense on its own. A `$code` is also shown large in
     * the HTML version, and a `$link` also becomes a button there.
     */
    public function send(string $to, string $subject, string $body, ?string $code = null, ?MailLink $link = null): void;
}
