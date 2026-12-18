<?php

declare(strict_types=1);

namespace OwnPass\Record;

use OwnPass\Http\ProblemException;

final class RecordBody
{
    /**
     * A key or data value over the limit is 413, before the shape is looked at.
     *
     * @param array<string, mixed> $body
     */
    public static function assertSizes(array $body): void
    {
        $large = [];
        if (is_string($body['key'] ?? null) && strlen($body['key']) > RecordService::MAX_KEY_LENGTH) {
            $large[] = ['field' => 'key', 'message' => 'Too long'];
        }
        if (is_string($body['data'] ?? null) && strlen($body['data']) > RecordService::MAX_DATA_LENGTH) {
            $large[] = ['field' => 'data', 'message' => 'Too long'];
        }
        if ($large !== []) {
            throw new ProblemException(413, 'too_large', 'A key or data value is too large', $large);
        }
    }
}
