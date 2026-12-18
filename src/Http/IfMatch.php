<?php

declare(strict_types=1);

namespace OwnPass\Http;

use Psr\Http\Message\ServerRequestInterface;

final class IfMatch
{
    /** The revision in an `If-Match: "3"` header. A missing header is 428, a malformed one 400. */
    public static function revision(ServerRequestInterface $request): int
    {
        $header = $request->getHeaderLine('If-Match');
        if ($header === '') {
            throw new ProblemException(428, 'precondition_required', 'An If-Match header with the revision is required');
        }
        if (preg_match('/^"([0-9]{1,9})"$/', $header, $m) !== 1 || (int) $m[1] < 1) {
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'If-Match', 'message' => 'Must be a revision in quotes']]);
        }

        return (int) $m[1];
    }
}
