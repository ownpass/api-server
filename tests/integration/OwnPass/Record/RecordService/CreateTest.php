<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\RecordService;

use OwnPass\Record\RecordService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(RecordService::class)]
#[CoversMethod(RecordService::class, 'create')]
final class CreateTest extends RecordTestCase
{
    public function testStoresTheRecordForTheCallerAtRevisionOne(): void
    {
        // Arrange
        $key = self::enc('K');
        $data = self::enc('D');

        // Act
        $record = $this->records->create($this->access, self::RECORD, $key, $data);

        // Assert
        self::assertSame(self::RECORD, $record['id']);
        self::assertSame($this->access->accountId, $record['ownerId']);
        self::assertSame(1, $record['revision']);
        self::assertSame('owner', $record['access']);
        self::assertSame('vault', $record['keyType']);
        self::assertSame([$key, $data], [$record['key'], $record['data']]);
        self::assertSame([], $record['shares']);
        self::assertNull($record['deletedAt']);
    }

    public function testAnIdThatExistsIsAConflictEvenForAnotherAccount(): void
    {
        // Arrange
        $this->records->create($this->bob, self::RECORD, self::enc('K'), self::enc('D'));

        // Act
        $problem = $this->problemOf(fn () => $this->create());

        // Assert
        self::assertSame(409, $problem->status);
        self::assertSame('already_exists', $problem->problemCode);
    }
}
