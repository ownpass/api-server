<?php

declare(strict_types=1);

namespace OwnPass\Database;

/** Moments as the database holds them: UTC, without a zone. PHP supplies them, so every database agrees. */
final class Time
{
    private const FORMAT = 'Y-m-d H:i:s';

    /** Now, moved by a number of seconds. */
    public static function at(int $seconds = 0): string
    {
        return gmdate(self::FORMAT, time() + $seconds);
    }

    public static function read(string $stored): \DateTimeImmutable
    {
        return new \DateTimeImmutable($stored, new \DateTimeZone('UTC'));
    }
}
