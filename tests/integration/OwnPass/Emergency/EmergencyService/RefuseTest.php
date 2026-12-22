<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Emergency\EmergencyService;

use OwnPass\Emergency\EmergencyService;
use OwnPass\Tests\Integration\EmergencyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(EmergencyService::class)]
#[CoversMethod(EmergencyService::class, 'refuse')]
final class RefuseTest extends EmergencyTestCase
{
    public function testTakesAccessBackAfterTheRelease(): void
    {
        $this->grant(1);
        $this->emergency->request($this->bob, self::GRANT);
        $this->age(1);

        $grant = $this->emergency->refuse($this->access, self::GRANT);

        self::assertSame('ready', $grant['status']);
    }

    public function testIsNotForTheContact(): void
    {
        $this->grant();

        $problem = $this->problemOf(fn () => $this->emergency->refuse($this->bob, self::GRANT));

        self::assertSame(404, $problem->status);
    }
}
