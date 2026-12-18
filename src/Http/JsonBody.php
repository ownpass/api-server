<?php

declare(strict_types=1);

namespace OwnPass\Http;

use Psr\Http\Message\ServerRequestInterface;

final class JsonBody
{
    /** @return array<string, mixed> */
    public static function object(ServerRequestInterface $request): array
    {
        $decoded = json_decode((string) $request->getBody(), true);
        if (!is_array($decoded) || ($decoded !== [] && array_is_list($decoded))) {
            throw new ProblemException(400, 'validation_failed', 'The body must be a JSON object');
        }

        return $decoded;
    }
}
