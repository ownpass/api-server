<?php

declare(strict_types=1);

namespace OwnPass\Emergency;

use OwnPass\Database\Time;

/** When a request turns into a release. Nothing is stored for it: the clock decides (crypto-spec 7.10.3). */
final class Grant
{
    public const DAY = 86400;

    /** The moment the contact gets access, as a Unix time, or null when no access was requested. */
    public static function availableAt(?string $requestedAt, int $waitDays): ?int
    {
        return $requestedAt === null ? null : Time::read($requestedAt)->getTimestamp() + $waitDays * self::DAY;
    }

    public static function status(?string $requestedAt, int $waitDays, int $now): string
    {
        $available = self::availableAt($requestedAt, $waitDays);
        if ($available === null) {
            return 'ready';
        }

        return $now >= $available ? 'released' : 'requested';
    }
}
