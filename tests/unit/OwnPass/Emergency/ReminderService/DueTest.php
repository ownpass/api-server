<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Emergency\ReminderService;

use OwnPass\Emergency\ReminderService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReminderService::class)]
#[CoversMethod(ReminderService::class, 'due')]
final class DueTest extends TestCase
{
    /** @return iterable<string, array{int, int, int}> waiting days, hours since the request, stage */
    public static function stages(): iterable
    {
        yield 'just requested' => [14, 0, 0];
        yield 'before halfway' => [14, 7 * 24 - 1, 0];
        yield 'halfway' => [14, 7 * 24, 1];
        yield 'one day left' => [14, 13 * 24, 2];
        yield 'over' => [14, 14 * 24, 3];
        yield 'a single day, halfway' => [1, 12, 1];
        yield 'a single day, just requested' => [1, 0, 0];
        yield 'a single day, over' => [1, 24, 3];
    }

    #[DataProvider('stages')]
    public function testNamesTheLatestMailThatIsDue(int $waitDays, int $hours, int $stage): void
    {
        $now = gmmktime(0, 0, 0, 1, 1, 2027) + $hours * 3600;

        $due = ReminderService::due('2027-01-01 00:00:00', $waitDays, $now);

        self::assertSame($stage, $due);
    }
}
