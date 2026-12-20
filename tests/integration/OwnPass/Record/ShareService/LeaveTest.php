<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\ShareService;

use OwnPass\Record\ShareService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(ShareService::class)]
#[CoversMethod(ShareService::class, 'leave')]
final class LeaveTest extends RecordTestCase
{
    public function testTheRecipientLosesAccessAndTheKeyIsCleared(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $this->shares->leave($this->bob, self::RECORD, $this->bobId);

        // Assert
        self::assertSame(404, $this->problemOf(fn () => $this->records->get($this->bob, self::RECORD))->status);
        self::assertNull($this->scalar('SELECT share_key FROM record_shares'));
    }

    public function testTheOwnersOtherDevicesSeeTheShareList(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();
        $cursor = $this->cursorOf($this->access);

        // Act
        $this->shares->leave($this->bob, self::RECORD, $this->bobId);

        // Assert
        $page = $this->records->list($this->access, $cursor, 100);
        self::assertSame([], $page['records'][0]['shares']);
    }

    public function testTheOwnerCannotUseLeaveToRevoke(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $problem = $this->problemOf(fn () => $this->shares->leave($this->access, self::RECORD, $this->bobId));

        // Assert
        self::assertSame(403, $problem->status);
        self::assertSame(self::enc('S'), $this->scalar('SELECT share_key FROM record_shares'));
    }

    public function testARecipientCannotRemoveSomeoneElse(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $problem = $this->problemOf(fn () => $this->shares->leave($this->bob, self::RECORD, $this->access->accountId));

        // Assert
        self::assertSame(403, $problem->status);
    }

    public function testAStrangerGetsNotFound(): void
    {
        // Arrange
        $this->create();

        // Act
        $problem = $this->problemOf(fn () => $this->shares->leave($this->bob, self::RECORD, $this->bobId));

        // Assert
        self::assertSame(404, $problem->status);
    }
}
