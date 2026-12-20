<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Record\RecordService;

use OwnPass\Record\RecordService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(RecordService::class)]
#[CoversMethod(RecordService::class, 'list')]
final class ListTest extends RecordTestCase
{
    /**
     * @param array{records: list<array<string, mixed>>} $page
     * @return list<string>
     */
    private function ids(array $page): array
    {
        return array_column($page['records'], 'id');
    }

    public function testAFullListHasTheOwnedAndTheSharedRecordsButNoTombstones(): void
    {
        // Arrange
        $this->create(self::RECORD);
        $this->create(self::OTHER_RECORD);
        $this->records->delete($this->access, self::OTHER_RECORD, 1);
        $this->records->create($this->bob, '0193a7c0-0000-7000-8000-000000000b01', self::enc('K'), self::enc('D'));
        $this->shares->create($this->bob, '0193a7c0-0000-7000-8000-000000000b01', $this->access->accountId, 'view', self::enc('S'));

        // Act
        $page = $this->records->list($this->access, null, 100);

        // Assert
        self::assertSame([self::RECORD, '0193a7c0-0000-7000-8000-000000000b01'], $this->ids($page));
        self::assertFalse($page['hasMore']);
    }

    public function testASinceCursorReturnsOnlyWhatChangedAfterIt(): void
    {
        // Arrange
        $this->create(self::RECORD);
        $cursor = $this->cursorOf($this->access);
        $this->create(self::OTHER_RECORD);

        // Act
        $page = $this->records->list($this->access, $cursor, 100);

        // Assert
        self::assertSame([self::OTHER_RECORD], $this->ids($page));
    }

    public function testASinceListIncludesTombstones(): void
    {
        // Arrange
        $this->create();
        $cursor = $this->cursorOf($this->access);
        $this->records->delete($this->access, self::RECORD, 1);

        // Act
        $page = $this->records->list($this->access, $cursor, 100);

        // Assert
        self::assertNotNull($page['records'][0]['deletedAt']);
        self::assertNull($page['records'][0]['key']);
        self::assertNull($page['records'][0]['data']);
    }

    public function testAnEditShowsUpAgainAndTheSameCursorThenReturnsNothing(): void
    {
        // Arrange
        $this->create();
        $cursor = $this->cursorOf($this->access);
        $this->records->update($this->access, self::RECORD, 1, null, self::enc('N'));
        $page = $this->records->list($this->access, $cursor, 100);

        // Act
        $next = $this->records->list($this->access, $page['cursor'], 100);

        // Assert
        self::assertSame([self::RECORD], $this->ids($page));
        self::assertSame([], $next['records']);
        self::assertSame($page['cursor'], $next['cursor']);
    }

    public function testPagesFollowEachOtherUntilHasMoreIsFalse(): void
    {
        // Arrange
        foreach (['01', '02', '03'] as $n) {
            $this->create('0193a7c0-0000-7000-8000-0000000000' . $n);
        }

        // Act
        $first = $this->records->list($this->access, null, 2);
        $second = $this->records->list($this->access, $first['cursor'], 2);

        // Assert (a first page is a full list, and its cursor then continues as a change feed)
        self::assertTrue($first['hasMore']);
        self::assertCount(2, $first['records']);
        self::assertFalse($second['hasMore']);
        self::assertSame(['0193a7c0-0000-7000-8000-000000000003'], $this->ids($second));
    }

    public function testAShareChangeReachesTheRecipientAndTheOwner(): void
    {
        // Arrange
        $this->create();
        $aliceCursor = $this->cursorOf($this->access);
        $bobCursor = $this->cursorOf($this->bob);

        // Act
        $this->shareWithBob('view');

        // Assert
        $forBob = $this->records->list($this->bob, $bobCursor, 100);
        $forAlice = $this->records->list($this->access, $aliceCursor, 100);
        self::assertSame([self::RECORD], $this->ids($forBob));
        self::assertSame(self::enc('S'), $forBob['records'][0]['key']);
        self::assertSame([$this->bobId], array_column($forAlice['records'][0]['shares'], 'recipientId'));
        self::assertSame(1, $forAlice['records'][0]['revision']);
    }

    public function testALeftShareArrivesAsATombstoneForTheRecipient(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();
        $cursor = $this->cursorOf($this->bob);

        // Act
        $this->shares->leave($this->bob, self::RECORD, $this->bobId);

        // Assert
        $page = $this->records->list($this->bob, $cursor, 100);
        self::assertSame([self::RECORD], $this->ids($page));
        self::assertNotNull($page['records'][0]['deletedAt']);
        self::assertNull($page['records'][0]['key']);
        self::assertSame([], $this->records->list($this->bob, null, 100)['records']);
    }

    public function testADeletedSharedRecordArrivesAsATombstoneForTheRecipient(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();
        $cursor = $this->cursorOf($this->bob);

        // Act
        $this->records->delete($this->access, self::RECORD, 1);

        // Assert
        $page = $this->records->list($this->bob, $cursor, 100);
        self::assertNotNull($page['records'][0]['deletedAt']);
        self::assertNull($page['records'][0]['data']);
    }

    public function testNeverShowsTheRecordsOfOtherAccounts(): void
    {
        // Arrange
        $this->create();

        // Act
        $page = $this->records->list($this->bob, null, 100);

        // Assert
        self::assertSame([], $page['records']);
    }

    public function testACursorOlderThanThePurgedTombstonesIsExpired(): void
    {
        // Arrange
        $this->create();
        $cursor = $this->cursorOf($this->access);
        $this->db->executeStatement("UPDATE sync_state SET tombstone_floor = (SELECT last_value FROM change_seq) + 5");

        // Act
        $problem = $this->problemOf(fn () => $this->records->list($this->access, $cursor, 100));

        // Assert
        self::assertSame(410, $problem->status);
        self::assertSame('cursor_expired', $problem->problemCode);
    }

    public function testAnInvalidCursorIs400(): void
    {
        // Arrange
        $cursor = 'not-a-cursor';

        // Act
        $problem = $this->problemOf(fn () => $this->records->list($this->access, $cursor, 100));

        // Assert
        self::assertSame(400, $problem->status);
    }
}
