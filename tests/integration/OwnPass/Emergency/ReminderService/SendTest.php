<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Emergency\ReminderService;

use OwnPass\Emergency\ReminderService;
use OwnPass\Tests\Integration\EmergencyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(ReminderService::class)]
#[CoversMethod(ReminderService::class, 'send')]
final class SendTest extends EmergencyTestCase
{
    private function requestedDaysAgo(int $days): void
    {
        $this->grant(14);
        $this->emergency->request($this->bob, self::GRANT);
        $this->age($days);
        $this->mails = [];
    }

    public function testMailsBothSidesAtTheReleaseOnce(): void
    {
        // Arrange
        $this->requestedDaysAgo(14);
        $reminders = new ReminderService($this->db, $this->recordingMailer(), 'https://vault.example.com');

        // Act
        $first = $reminders->send();
        $second = $reminders->send();

        // Assert
        self::assertSame([1, 0], [$first, $second]);
        self::assertCount(2, $this->mails);
    }

    public function testTriesAgainAfterAFailedMail(): void
    {
        $this->requestedDaysAgo(7);
        (new ReminderService($this->db, $this->failingMailer(), 'https://vault.example.com'))->send();

        $sent = (new ReminderService($this->db, $this->recordingMailer(), 'https://vault.example.com'))->send();

        self::assertSame(1, $sent);
    }
}
