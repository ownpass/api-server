<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\RecordService;

use OwnPass\Record\RecordService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(RecordService::class)]
#[CoversMethod(RecordService::class, 'get')]
final class GetTest extends RecordTestCase
{
    public function testReturnsTheOwnersRecordWithItsShares(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('edit');

        // Act
        $record = $this->records->get($this->access, self::RECORD);

        // Assert
        self::assertSame('owner', $record['access']);
        self::assertSame([$this->bobId], array_column($record['shares'], 'recipientId'));
    }

    public function testShowsARecipientTheShareKeyAndTheOwnersPublicKey(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('view', key: 'S');

        // Act
        $record = $this->records->get($this->bob, self::RECORD);

        // Assert
        self::assertSame('view', $record['access']);
        self::assertSame('share', $record['keyType']);
        self::assertSame(self::enc('S'), $record['key']);
        self::assertArrayHasKey('ownerPublicKey', $record);
        self::assertArrayNotHasKey('shares', $record);
    }

    public function testARecordOfAnotherAccountIsNotFound(): void
    {
        // Arrange
        $this->create();

        // Act
        $problem = $this->problemOf(fn () => $this->records->get($this->bob, self::RECORD));

        // Assert
        self::assertSame(404, $problem->status);
    }

    public function testADeletedRecordIsNotFound(): void
    {
        // Arrange
        $this->create();
        $this->records->delete($this->access, self::RECORD, 1);

        // Act
        $problem = $this->problemOf(fn () => $this->records->get($this->access, self::RECORD));

        // Assert
        self::assertSame(404, $problem->status);
    }
}
