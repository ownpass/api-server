<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Emergency\EmergencyService;

use OwnPass\Emergency\EmergencyService;
use OwnPass\Tests\Integration\EmergencyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(EmergencyService::class)]
#[CoversMethod(EmergencyService::class, 'request')]
final class RequestTest extends EmergencyTestCase
{
    public function testStartsTheWaitingPeriodAndMailsTheOwner(): void
    {
        $this->grant();
        $this->mails = [];

        $grant = $this->emergency->request($this->bob, self::GRANT);

        self::assertSame('requested', $grant['status']);
        self::assertCount(1, $this->mails);
    }

    public function testDoesNotStartWhenTheOwnerCannotBeMailed(): void
    {
        $this->grant();
        $silent = $this->service($this->failingMailer());

        $problem = $this->problemOf(fn () => $silent->request($this->bob, self::GRANT));

        self::assertSame('mail_unavailable', $problem->problemCode);
        self::assertNull($this->scalar('SELECT requested_at FROM emergency_grants'));
    }

    public function testIsNotForTheOwner(): void
    {
        $this->grant();

        $problem = $this->problemOf(fn () => $this->emergency->request($this->access, self::GRANT));

        self::assertSame(404, $problem->status);
    }

    public function testWorksWhenTheOwnerIsDeactivated(): void
    {
        $this->grant();
        $this->db->executeStatement("UPDATE accounts SET status = 'inactive' WHERE id = ?", [$this->access->accountId]);

        $grant = $this->emergency->request($this->bob, self::GRANT);

        self::assertSame('requested', $grant['status']);
    }
}
