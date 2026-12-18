<?php

declare(strict_types=1);

namespace OwnPass\Record;

use OwnPass\Http\ProblemException;

/** The opaque position in the change feed: the change_seq of the last record a client received. */
final class SyncCursor
{
    public static function encode(int $seq): string
    {
        return rtrim(strtr(base64_encode('v1:' . $seq), '+/', '-_'), '=');
    }

    public static function decode(string $cursor): int
    {
        $plain = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($plain === false || preg_match('/^v1:([0-9]{1,18})$/', $plain, $m) !== 1) {
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'since', 'message' => 'Not a cursor']]);
        }

        return (int) $m[1];
    }
}
