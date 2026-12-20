<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\ShareService;

use OwnPass\Record\ShareService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(ShareService::class)]
#[CoversMethod(ShareService::class, 'create')]
final class CreateTest extends RecordTestCase
{
    public function testSharesTheRecordAndStoresTheWrappedKey(): void
    {
        // Arrange
        $this->create();

        // Act
        $share = $this->shares->create($this->access, self::RECORD, $this->bobId, 'edit', self::enc('S'));

        // Assert
        self::assertSame($this->bobId, $share['recipientId']);
        self::assertSame('edit', $share['access']);
        self::assertSame(self::enc('S'), $this->scalar('SELECT share_key FROM record_shares'));
    }

    public function testDoesNotChangeTheRevision(): void
    {
        // Arrange
        $this->create();

        // Act
        $this->shareWithBob();

        // Assert
        self::assertSame(1, $this->scalar("SELECT revision FROM records WHERE id = '" . self::RECORD . "'"));
    }

    public function testSharingTwiceIsAConflict(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $problem = $this->problemOf(fn () => $this->shareWithBob());

        // Assert
        self::assertSame(409, $problem->status);
    }

    public function testASharedAgainAfterLeavingGetsAFreshShare(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('view', key: 'S');
        $this->shares->leave($this->bob, self::RECORD, $this->bobId);

        // Act
        $this->shareWithBob('edit', key: 'T');

        // Assert
        self::assertSame(self::enc('T'), $this->records->get($this->bob, self::RECORD)['key']);
        self::assertSame('edit', $this->records->get($this->bob, self::RECORD)['access']);
    }

    public function testCannotShareWithTheOwner(): void
    {
        // Arrange
        $this->create();

        // Act
        $problem = $this->problemOf(fn () => $this->shares->create($this->access, self::RECORD, $this->access->accountId, 'view', self::enc('S')));

        // Assert
        self::assertSame(400, $problem->status);
    }

    public function testCannotShareWithAnInactiveOrUnknownAccount(): void
    {
        // Arrange
        $this->create();
        $this->db->executeStatement("UPDATE accounts SET status = 'inactive' WHERE email = 'bob@example.com'");

        // Act
        $inactive = $this->problemOf(fn () => $this->shareWithBob());
        $unknown = $this->problemOf(fn () => $this->shares->create($this->access, self::RECORD, '0193a7c0-0000-7000-8000-00000000dead', 'view', self::enc('S')));

        // Assert
        self::assertSame(400, $inactive->status);
        self::assertSame(400, $unknown->status);
    }

    public function testARecipientCannotShareOnwards(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('edit');

        // Act
        $problem = $this->problemOf(fn () => $this->shares->create($this->bob, self::RECORD, $this->access->accountId, 'view', self::enc('S')));

        // Assert
        self::assertSame(403, $problem->status);
    }

    public function testAStrangerGetsNotFound(): void
    {
        // Arrange
        $this->create();

        // Act
        $problem = $this->problemOf(fn () => $this->shares->create($this->bob, self::RECORD, $this->access->accountId, 'view', self::enc('S')));

        // Assert
        self::assertSame(404, $problem->status);
    }
}
