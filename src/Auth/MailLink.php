<?php

declare(strict_types=1);

namespace OwnPass\Auth;

/** A button in a mail: what it says and where it goes. */
final readonly class MailLink
{
    public function __construct(public string $label, public string $url)
    {
    }
}
