<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Emergency\EmergencyService;

use OwnPass\Emergency\EmergencyService;
use OwnPass\Tests\Integration\EmergencyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(EmergencyService::class)]
#[CoversMethod(EmergencyService::class, 'update')]
final class UpdateTest extends EmergencyTestCase
{
    public function testChangesTheWaitingPeriod(): void
    {
        $this->grant();

        $grant = $this->emergency->update($this->access, self::GRANT, self::AUTH_KEY, 3);

        self::assertSame(3, $grant['waitDays']);
    }

    public function testIsRefusedWhileAccessIsRequested(): void
    {
        $this->grant();
        $this->emergency->request($this->bob, self::GRANT);

        $problem = $this->problemOf(fn () => $this->emergency->update($this->access, self::GRANT, self::AUTH_KEY, 1));

        self::assertSame('conflict', $problem->problemCode);
    }
}
