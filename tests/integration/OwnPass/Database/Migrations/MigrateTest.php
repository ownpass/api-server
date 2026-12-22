<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Database\Migrations;

use Doctrine\DBAL\Connection;
use OwnPass\Database\Migrations;
use OwnPass\Tests\Integration\ScratchDatabase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

/** Integration test: needs the `db` service, and works in a scratch database. */
#[CoversClass(Migrations::class)]
#[CoversMethod(Migrations::class, 'migrate')]
final class MigrateTest extends TestCase
{
    private Connection $db;

    private ScratchDatabase $scratch;

    protected function setUp(): void
    {
        $this->scratch = ScratchDatabase::open('migrate_test');
        $this->db = $this->scratch->db;
    }

    protected function tearDown(): void
    {
        $this->scratch->drop();
    }

    public function testAppliesTheRealSchemaOnceAndSecondRunDoesNothing(): void
    {
        // Act
        $first = Migrations::migrate($this->db);
        $second = Migrations::migrate($this->db);

        // Assert
        self::assertSame([3, 0], [$first, $second]);
    }

    public function testTombstoneMustHaveNoCiphertext(): void
    {
        // Arrange
        Migrations::migrate($this->db);
        $this->db->executeStatement(
            "INSERT INTO accounts (id, email, email_key, name, name_key, role, status, kdf, auth_verifier, protected_vault_key, public_key,"
            . " encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key)"
            . " VALUES ('0193a7c0-0000-7000-8000-000000000001', 'a@example.com', 'a@example.com', 'A', 'a', 'admin', 'active', '{}', 'x', 'x', 'x', 'x', 'x', 'x')",
        );

        // Act
        $this->expectException(\Doctrine\DBAL\Exception::class);
        $this->db->executeStatement(
            "INSERT INTO records (id, owner_id, record_key, data, change_seq, deleted_at)"
            . " VALUES ('0193a7c0-0000-7000-8000-000000000002', '0193a7c0-0000-7000-8000-000000000001', 'k', 'd', 1, CURRENT_TIMESTAMP)",
        );

        // Assert: the exception above is the assertion.
    }
}
