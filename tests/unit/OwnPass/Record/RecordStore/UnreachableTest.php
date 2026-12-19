<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Record\RecordStore;

use OwnPass\Record\RecordStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RecordStore::class)]
#[CoversMethod(RecordStore::class, 'unreachable')]
final class UnreachableTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>, bool}> */
    public static function rows(): iterable
    {
        yield 'live share of an active owner' => [['removed_at' => null, 'owner_status' => 'active'], false];
        yield 'ended share' => [['removed_at' => '2026-01-01', 'owner_status' => 'active'], true];
        yield 'deactivated owner' => [['removed_at' => null, 'owner_status' => 'inactive'], true];
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('rows')]
    public function testTellsWhetherARecipientCanStillOpenTheRecord(array $row, bool $expected): void
    {
        $result = RecordStore::unreachable($row);

        self::assertSame($expected, $result);
    }
}
