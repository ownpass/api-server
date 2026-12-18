<?php

declare(strict_types=1);

namespace OwnPass\Account;

/** One owned record in a vault key rotation: its new wrapped key and, for a full rotation, new data and share keys. */
final class RotatedRecord
{
    /** @param list<array{recipientId: string, access: string, key: string}>|null $shares */
    public function __construct(
        public readonly string $id,
        public readonly int $expectedRevision,
        public readonly string $key,
        public readonly ?string $data,
        public readonly ?array $shares,
    ) {
    }
}
