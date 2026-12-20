<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Maintenance;

use OwnPass\Database\Time;
use OwnPass\Maintenance;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(Maintenance::class)]
#[CoversMethod(Maintenance::class, 'purge')]
final class PurgeTest extends RecordTestCase
{
    private Maintenance $maintenance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->maintenance = new Maintenance($this->db, 90);
    }

    public function testRemovesOldRateLimitRowsAndKeepsRecentOnes(): void
    {
        // Arrange
        $this->db->executeStatement("INSERT INTO rate_limits (bucket, window_start, hits) VALUES ('old', " . (time() - 3 * 86400) . ", 1), ('new', " . time() . ", 1)");

        // Act
        $this->maintenance->purge();

        // Assert
        self::assertSame(0, $this->scalar("SELECT count(*) FROM rate_limits WHERE bucket = 'old'"));
        self::assertSame(1, $this->scalar("SELECT count(*) FROM rate_limits WHERE bucket = 'new'"));
    }

    public function testRemovesExpiredTokensButKeepsLiveOnes(): void
    {
        // Arrange
        $live = $this->scalar('SELECT count(*) FROM tokens');
        $this->db->executeStatement("UPDATE tokens SET expires_at = '" . Time::at(-60) . "' WHERE kind = 'refresh'");

        // Act
        $removed = $this->maintenance->purge();

        // Assert
        self::assertSame(1, $removed['tokens']);
        self::assertSame($live - 1, $this->scalar('SELECT count(*) FROM tokens'));
    }

    public function testKeepsAUsedRefreshTokenUntilItExpires(): void
    {
        // Arrange
        $this->db->executeStatement("UPDATE tokens SET used_at = CURRENT_TIMESTAMP WHERE kind = 'refresh'");
        $before = $this->scalar('SELECT count(*) FROM tokens');

        // Act
        $this->maintenance->purge();

        // Assert
        self::assertSame($before, $this->scalar('SELECT count(*) FROM tokens'));
    }

    public function testRemovesOldTombstonesAndRaisesTheFloorSoStaleCursorsAreRefused(): void
    {
        // Arrange
        $this->create(self::RECORD);
        $this->create(self::OTHER_RECORD);
        $cursor = $this->cursorOf($this->access);
        $this->records->delete($this->access, self::RECORD, 1);
        $this->db->executeStatement("UPDATE records SET deleted_at = '" . Time::at(-100 * 86400) . "' WHERE id = '" . self::RECORD . "'");

        // Act
        $removed = $this->maintenance->purge();

        // Assert
        self::assertSame(1, $removed['tombstones']);
        self::assertSame(1, $this->scalar('SELECT count(*) FROM records'));
        self::assertSame(410, $this->problemOf(fn () => $this->records->list($this->access, $cursor, 10))->status);
    }

    public function testAFreshCursorStillWorksAfterAPurge(): void
    {
        // Arrange
        $this->create(self::RECORD);
        $this->records->delete($this->access, self::RECORD, 1);
        $this->db->executeStatement("UPDATE records SET deleted_at = '" . Time::at(-100 * 86400) . "'");
        $this->maintenance->purge();
        $cursor = $this->cursorOf($this->access);
        $this->create(self::OTHER_RECORD);

        // Act
        $page = $this->records->list($this->access, $cursor, 10);

        // Assert
        self::assertSame([self::OTHER_RECORD], array_column($page['records'], 'id'));
    }

    public function testKeepsRecentTombstones(): void
    {
        // Arrange
        $this->create();
        $this->records->delete($this->access, self::RECORD, 1);

        // Act
        $removed = $this->maintenance->purge();

        // Assert
        self::assertSame(0, $removed['tombstones']);
    }

    public function testRemovesOldEndedShares(): void
    {
        // Arrange
        $this->create();
        $this->shareWithBob();
        $this->shares->leave($this->bob, self::RECORD, $this->bobId);
        $this->db->executeStatement("UPDATE record_shares SET removed_at = '" . Time::at(-100 * 86400) . "'");

        // Act
        $removed = $this->maintenance->purge();

        // Assert
        self::assertSame(1, $removed['shares']);
    }

    public function testRemovesAcceptedInvitationsAfterAMonth(): void
    {
        // Arrange
        $this->db->executeStatement(
            "INSERT INTO invitations (id, email, email_key, name, name_key, role, token_hash, expires_at, accepted_at)"
            . " VALUES ('0193a7c0-0000-7000-8000-0000000000f1', 'old@example.com', 'old@example.com', 'Old', 'old', 'user', 'h1', CURRENT_TIMESTAMP, '" . Time::at(-40 * 86400) . "'),"
            . " ('0193a7c0-0000-7000-8000-0000000000f2', 'open@example.com', 'open@example.com', 'Open', 'open', 'user', 'h2', '" . Time::at(86400) . "', NULL)",
        );

        // Act
        $removed = $this->maintenance->purge();

        // Assert
        self::assertSame(1, $removed['invitations']);
        self::assertSame(1, $this->scalar('SELECT count(*) FROM invitations'));
    }
}
