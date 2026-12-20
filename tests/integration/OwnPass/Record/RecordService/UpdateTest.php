<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\RecordService;

use OwnPass\Record\RecordService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(RecordService::class)]
#[CoversMethod(RecordService::class, 'update')]
final class UpdateTest extends RecordTestCase
{
    public function testTheOwnerReplacesTheDataAndTheRevisionGoesUp(): void
    {
        // Arrange
        $this->create();

        // Act
        $record = $this->records->update($this->access, self::RECORD, 1, null, self::enc('N'));

        // Assert
        self::assertSame(2, $record['revision']);
        self::assertSame(self::enc('N'), $record['data']);
        self::assertSame(self::enc('K'), $record['key']);
    }

    public function testTheOwnerMayReplaceTheKeyOfAnUnsharedRecord(): void
    {
        // Arrange
        $this->create();

        // Act
        $record = $this->records->update($this->access, self::RECORD, 1, self::enc('Q'), self::enc('N'));

        // Assert
        self::assertSame(self::enc('Q'), $record['key']);
    }

    public function testTheKeyOfASharedRecordOnlyChangesWithRotate(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();

        // Act
        $problem = $this->problemOf(fn () => $this->records->update($this->access, self::RECORD, 1, self::enc('Q'), self::enc('N')));

        // Assert
        self::assertSame(400, $problem->status);
    }

    public function testAStaleRevisionIs412AndChangesNothing(): void
    {
        // Arrange
        $this->create();
        $this->records->update($this->access, self::RECORD, 1, null, self::enc('N'));

        // Act
        $problem = $this->problemOf(fn () => $this->records->update($this->access, self::RECORD, 1, null, self::enc('X')));

        // Assert
        self::assertSame(412, $problem->status);
        self::assertSame('revision_conflict', $problem->problemCode);
        self::assertSame(self::enc('N'), $this->scalar("SELECT data FROM records WHERE id = '" . self::RECORD . "'"));
    }

    public function testARecipientWithEditAccessChangesTheDataOnly(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('edit');

        // Act
        $record = $this->records->update($this->bob, self::RECORD, 1, null, self::enc('B'));

        // Assert
        self::assertSame(self::enc('B'), $record['data']);
        self::assertSame(self::enc('S'), $record['key']);
        self::assertSame(self::enc('K'), $this->scalar("SELECT record_key FROM records WHERE id = '" . self::RECORD . "'"));
    }

    public function testARecipientWithViewAccessIsForbidden(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('view');

        // Act
        $problem = $this->problemOf(fn () => $this->records->update($this->bob, self::RECORD, 1, null, self::enc('B')));

        // Assert
        self::assertSame(403, $problem->status);
    }

    public function testARecipientCannotSendAKey(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob('edit');

        // Act
        $problem = $this->problemOf(fn () => $this->records->update($this->bob, self::RECORD, 1, self::enc('Q'), self::enc('B')));

        // Assert
        self::assertSame(403, $problem->status);
    }

    public function testAStrangerGetsNotFound(): void
    {
        // Arrange
        $this->create();

        // Act
        $problem = $this->problemOf(fn () => $this->records->update($this->bob, self::RECORD, 1, null, self::enc('B')));

        // Assert
        self::assertSame(404, $problem->status);
    }
}
