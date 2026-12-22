<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Emergency\EmergencyService;

use OwnPass\Emergency\EmergencyService;
use OwnPass\Tests\Integration\EmergencyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(EmergencyService::class)]
#[CoversMethod(EmergencyService::class, 'create')]
final class CreateTest extends EmergencyTestCase
{
    public function testStoresAReadyGrantAndTellsTheContact(): void
    {
        $grant = $this->grant(2);

        self::assertSame(['ready', 2, $this->bobId], [$grant['status'], $grant['waitDays'], $grant['contact']['id']]);
        self::assertCount(1, $this->mails);
    }

    public function testRefusesAWrongPassword(): void
    {
        $problem = $this->problemOf(fn () => $this->emergency->create($this->access, str_repeat('a', 43), self::GRANT, $this->bobId, 14, self::enc('G')));

        self::assertSame('invalid_credentials', $problem->problemCode);
    }

    public function testRefusesTheOwnerAsContact(): void
    {
        $problem = $this->problemOf(fn () => $this->emergency->create($this->access, self::AUTH_KEY, self::GRANT, $this->access->accountId, 14, self::enc('G')));

        self::assertSame(400, $problem->status);
    }

    public function testRefusesTheSameContactTwice(): void
    {
        $this->grant();

        $problem = $this->problemOf(fn () => $this->emergency->create($this->access, self::AUTH_KEY, '0193a7c0-0000-7000-8000-000000000e02', $this->bobId, 14, self::enc('G')));

        self::assertSame('already_exists', $problem->problemCode);
    }

    public function testIsRefusedWhileTurnedOff(): void
    {
        $off = $this->service($this->recordingMailer(), false);

        $problem = $this->problemOf(fn () => $off->create($this->access, self::AUTH_KEY, self::GRANT, $this->bobId, 14, self::enc('G')));

        self::assertSame('emergency_access_disabled', $problem->problemCode);
    }
}
