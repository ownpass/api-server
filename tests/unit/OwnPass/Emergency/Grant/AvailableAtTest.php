<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Emergency\Grant;

use OwnPass\Emergency\Grant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(Grant::class)]
#[CoversMethod(Grant::class, 'availableAt')]
final class AvailableAtTest extends TestCase
{
    public function testAddsTheWaitingDaysToTheRequestInUtc(): void
    {
        $available = Grant::availableAt('2027-01-01 12:00:00', 14);

        self::assertSame(gmmktime(12, 0, 0, 1, 15, 2027), $available);
    }

    public function testIsNullWithoutARequest(): void
    {
        $available = Grant::availableAt(null, 14);

        self::assertNull($available);
    }
}
