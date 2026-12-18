<?php

declare(strict_types=1);

namespace OwnPass\Record;

use OwnPass\Http\ProblemException;

/**
 * The opaque position in the change feed: the change_seq of the last record a client received, and the tombstone floor
 * that was in force when the cursor was issued. A purge that raises the floor later may have removed a delete the
 * client never saw, so the cursor then expires (410). A cursor issued after the purge stays good.
 */
final class SyncCursor
{
    public static function encode(int $seq, int $floor): string
    {
        return rtrim(strtr(base64_encode('v1:' . $seq . ':' . $floor), '+/', '-_'), '=');
    }

    /** @return array{seq: int, floor: int} */
    public static function decode(string $cursor): array
    {
        $plain = base64_decode(strtr($cursor, '-_', '+/'), true);
        if ($plain === false || preg_match('/^v1:([0-9]{1,18}):([0-9]{1,18})$/', $plain, $m) !== 1) {
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'since', 'message' => 'Not a cursor']]);
        }

        return ['seq' => (int) $m[1], 'floor' => (int) $m[2]];
    }
}
