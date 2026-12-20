<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Admin\AdminService;

use OwnPass\Admin\AdminService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

/** What deactivating an owner does to the accounts they share with. */
#[CoversClass(AdminService::class)]
#[CoversMethod(AdminService::class, 'deactivate')]
final class DeactivateTest extends RecordTestCase
{
    private AdminService $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new AdminService($this->db, $this->recordingMailer(), 'https://vault.example.com');
        // Bob stays behind as the administrator, so that Alice can be deactivated.
        $this->db->executeStatement("UPDATE accounts SET role = CASE WHEN email = 'alice@example.com' THEN 'user' ELSE 'admin' END");
        $this->create();
        $this->shareWithBob('edit');
    }

    public function testTheRecipientSeesATombstoneInTheFeed(): void
    {
        // Arrange
        $cursor = $this->cursorOf($this->bob);

        // Act
        $this->admin->deactivate($this->access->accountId);

        // Assert
        $records = $this->records->list($this->bob, $cursor, 100)['records'];
        self::assertCount(1, $records);
        self::assertNotNull($records[0]['deletedAt']);
        self::assertNull($records[0]['key']);
        self::assertNull($records[0]['data']);
    }

    public function testAFirstSyncLeavesTheRecordOut(): void
    {
        // Act
        $this->admin->deactivate($this->access->accountId);

        // Assert
        self::assertSame([], $this->records->list($this->bob, null, 100)['records']);
    }

    public function testTheRecipientCanNoLongerReadOrChangeTheRecord(): void
    {
        // Act
        $this->admin->deactivate($this->access->accountId);

        // Assert
        self::assertSame(404, $this->problemOf(fn () => $this->records->get($this->bob, self::RECORD))->status);
        self::assertSame(404, $this->problemOf(fn () => $this->records->update($this->bob, self::RECORD, 1, null, self::enc('D2')))->status);
    }
}
