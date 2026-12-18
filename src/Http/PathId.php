<?php

declare(strict_types=1);

namespace OwnPass\Http;

use Psr\Http\Message\ServerRequestInterface;

final class PathId
{
    /** A UUID path segment. Anything else cannot name a resource, so it is a 404 and not a 400. */
    public static function uuid(ServerRequestInterface $request, string $name): string
    {
        $value = (string) $request->getAttribute($name);
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $value) !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        return $value;
    }
}
