<?php

declare(strict_types=1);

namespace OwnPass\Icons;

interface WebClient
{
    /**
     * One GET over HTTPS, without following redirects. Null when there is no answer within the timeout, or when the
     * host may not be asked. A body longer than $maxBytes is cut off there.
     */
    public function get(string $host, string $path, int $maxBytes, int $timeoutSeconds): ?Response;
}
