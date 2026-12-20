<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Admin\AdminService;

use OwnPass\Admin\AdminService;
use OwnPass\Tests\Integration\RecordTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

/** What activating an owner again does to the accounts they share with. */
#[CoversClass(AdminService::class)]
#[CoversMethod(AdminService::class, 'activate')]
final class ActivateTest extends RecordTestCase
{
    public function testTheRecipientGetsTheRecordBack(): void
    {
        // Arrange
        $admin = new AdminService($this->db, $this->recordingMailer(), 'https://vault.example.com');
        $this->db->executeStatement("UPDATE accounts SET role = CASE WHEN email = 'alice@example.com' THEN 'user' ELSE 'admin' END");
        $this->create();
        $this->shareWithBob();
        $admin->deactivate($this->access->accountId);
        $cursor = $this->cursorOf($this->bob);

        // Act
        $admin->activate($this->access->accountId);

        // Assert
        $records = $this->records->list($this->bob, $cursor, 100)['records'];
        self::assertCount(1, $records);
        self::assertNull($records[0]['deletedAt']);
        self::assertSame(self::enc('S'), $records[0]['key']);
    }
}
