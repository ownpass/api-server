<?php

declare(strict_types=1);

namespace OwnPass\Auth;

interface Mailer
{
    public function send(string $to, string $subject, string $body): void;
}
