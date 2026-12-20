<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\RecordService;

use OwnPass\Record\RecordService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(RecordService::class)]
#[CoversMethod(RecordService::class, 'delete')]
final class DeleteTest extends RecordTestCase
{
    public function testLeavesATombstoneWithoutCiphertext(): void
    {
        // Arrange
        $this->create();

        // Act
        $this->records->delete($this->access, self::RECORD, 1);

        // Assert
        $id = self::RECORD;
        self::assertNull($this->scalar("SELECT record_key FROM records WHERE id = '$id'"));
        self::assertNull($this->scalar("SELECT data FROM records WHERE id = '$id'"));
        self::assertNotNull($this->scalar("SELECT deleted_at FROM records WHERE id = '$id'"));
        self::assertSame(2, $this->scalar("SELECT revision FROM records WHERE id = '$id'"));
    }

    public function testEndsTheSharesAndClearsTheirKeys(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $this->records->delete($this->access, self::RECORD, 1);

        // Assert
        self::assertSame(1, $this->scalar('SELECT count(*) FROM record_shares WHERE removed_at IS NOT NULL AND share_key IS NULL'));
    }

    public function testAStaleRevisionIs412(): void
    {
        // Arrange
        $this->create();

        // Act
        $problem = $this->problemOf(fn () => $this->records->delete($this->access, self::RECORD, 5));

        // Assert
        self::assertSame(412, $problem->status);
    }

    public function testDeletingAgainIsNotAnError(): void
    {
        // Arrange
        $this->create();
        $this->records->delete($this->access, self::RECORD, 1);

        // Act
        $this->records->delete($this->access, self::RECORD, 1);

        // Assert
        self::assertSame(2, $this->scalar("SELECT revision FROM records WHERE id = '" . self::RECORD . "'"));
    }

    public function testARecipientCannotDelete(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('edit');

        // Act
        $problem = $this->problemOf(fn () => $this->records->delete($this->bob, self::RECORD, 1));

        // Assert
        self::assertSame(403, $problem->status);
    }

    public function testAStrangerGetsNotFound(): void
    {
        // Arrange
        $this->create();

        // Act
        $problem = $this->problemOf(fn () => $this->records->delete($this->bob, self::RECORD, 1));

        // Assert
        self::assertSame(404, $problem->status);
    }
}
