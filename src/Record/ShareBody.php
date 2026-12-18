<?php

declare(strict_types=1);

namespace OwnPass\Record;

use OwnPass\Http\Fields;

final class ShareBody
{
    /**
     * A ShareCreate: recipientId, access and key.
     *
     * @param array<string, mixed> $item
     * @return array{recipientId: string, access: string, key: string}|null null when it has errors, which went to $parent
     */
    public static function read(array $item, string $prefix, Fields $parent): ?array
    {
        $fields = new Fields($item, ['recipientId', 'access', 'key'], $prefix);
        $recipient = $fields->uuid('recipientId');
        $access = $fields->string('access', '/^(view|edit)$/', 4, 4);
        $key = $fields->encString('key');
        $parent->absorb($fields);

        return $recipient !== null && $access !== null && $key !== null
            ? ['recipientId' => $recipient, 'access' => $access, 'key' => $key]
            : null;
    }
}
