<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Emergency\EmergencyService;

use OwnPass\Emergency\EmergencyService;
use OwnPass\Tests\Integration\EmergencyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(EmergencyService::class)]
#[CoversMethod(EmergencyService::class, 'vault')]
final class VaultTest extends EmergencyTestCase
{
    private function release(): void
    {
        $this->grant(2);
        $this->emergency->request($this->bob, self::GRANT);
        $this->age(2);
        $this->mails = [];
    }

    public function testHandsOutTheOwnRecordsOfTheOwnerAfterTheWait(): void
    {
        // Arrange
        $this->record($this->access->accountId);
        $this->record($this->bobId, '0193a7c0-0000-7000-8000-000000000a02');
        $this->release();

        // Act
        $vault = $this->emergency->vault($this->bob, self::GRANT, null, 100);

        // Assert
        self::assertSame([self::RECORD], array_column($vault['records'], 'id'));
        self::assertSame([self::enc('G'), null], [$vault['key'], $vault['next']]);
    }

    public function testPagesByRecordId(): void
    {
        $this->record($this->access->accountId);
        $this->record($this->access->accountId, '0193a7c0-0000-7000-8000-000000000a02');
        $this->release();

        $first = $this->emergency->vault($this->bob, self::GRANT, null, 1);

        self::assertSame(self::RECORD, $first['next']);
    }

    public function testTellsTheOwnerOnlyAtTheFirstRead(): void
    {
        $this->release();
        $this->emergency->vault($this->bob, self::GRANT, null, 100);

        $this->emergency->vault($this->bob, self::GRANT, null, 100);

        self::assertCount(1, $this->mails);
    }

    public function testIsClosedDuringTheWait(): void
    {
        $this->grant(2);
        $this->emergency->request($this->bob, self::GRANT);

        $problem = $this->problemOf(fn () => $this->emergency->vault($this->bob, self::GRANT, null, 100));

        self::assertSame('not_released', $problem->problemCode);
    }

    public function testIsNotForTheOwner(): void
    {
        $this->release();

        $problem = $this->problemOf(fn () => $this->emergency->vault($this->access, self::GRANT, null, 100));

        self::assertSame(404, $problem->status);
    }

    public function testIsRefusedWhileTurnedOff(): void
    {
        $this->release();
        $off = $this->service($this->recordingMailer(), false);

        $problem = $this->problemOf(fn () => $off->vault($this->bob, self::GRANT, null, 100));

        self::assertSame('emergency_access_disabled', $problem->problemCode);
    }
}
