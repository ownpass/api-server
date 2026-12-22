<?php

declare(strict_types=1);

namespace OwnPass\Icons;

/** What a website answered: enough to follow a redirect or read the body. */
final class Response
{
    public function __construct(public readonly int $status, public readonly string $body = '', public readonly ?string $location = null)
    {
    }
}
