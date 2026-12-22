<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Emergency\Grant;

use OwnPass\Emergency\Grant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Grant::class)]
#[CoversMethod(Grant::class, 'status')]
final class StatusTest extends TestCase
{
    public function testIsReadyWithoutARequest(): void
    {
        $status = Grant::status(null, 14, 0);

        self::assertSame('ready', $status);
    }

    /** @return iterable<string, array{int, string}> */
    public static function moments(): iterable
    {
        yield 'the second before the end' => [2 * 86400 - 1, 'requested'];
        yield 'the end of the waiting period' => [2 * 86400, 'released'];
    }

    #[DataProvider('moments')]
    public function testReleasesWhenTheWaitingPeriodIsOver(int $elapsed, string $expected): void
    {
        $now = gmmktime(12, 0, 0, 1, 1, 2027) + $elapsed;

        $status = Grant::status('2027-01-01 12:00:00', 2, $now);

        self::assertSame($expected, $status);
    }
}
