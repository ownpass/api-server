<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Database\Migrations;

use Doctrine\DBAL\Connection;
use OwnPass\Database\ConnectionFactory;
use OwnPass\Database\Migrations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

/** Integration test: needs the `db` service, and works in a scratch schema. */
#[CoversClass(Migrations::class)]
#[CoversMethod(Migrations::class, 'migrate')]
final class MigrateTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = ConnectionFactory::fromEnvironment();
        $this->db->executeStatement('DROP SCHEMA IF EXISTS migrate_test CASCADE; CREATE SCHEMA migrate_test; SET search_path TO migrate_test, public');
    }

    protected function tearDown(): void
    {
        $this->db->executeStatement('SET search_path TO public; DROP SCHEMA IF EXISTS migrate_test CASCADE');
    }

    public function testAppliesTheRealSchemaOnceAndSecondRunDoesNothing(): void
    {
        // Act
        $first = Migrations::migrate($this->db);
        $second = Migrations::migrate($this->db);

        // Assert
        self::assertSame([1, 0], [$first, $second]);
    }

    public function testTombstoneMustHaveNoCiphertext(): void
    {
        // Arrange
        Migrations::migrate($this->db);
        $this->db->executeStatement(
            "INSERT INTO accounts (id, email, name, role, status, kdf, auth_verifier, protected_vault_key, public_key,"
            . " encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key)"
            . " VALUES ('0193a7c0-0000-7000-8000-000000000001', 'a@example.com', 'A', 'admin', 'active', '{}', 'x', 'x', 'x', 'x', 'x', 'x')",
        );

        // Act
        $this->expectException(\Doctrine\DBAL\Exception::class);
        $this->db->executeStatement(
            "INSERT INTO records (id, owner_id, key, data, deleted_at)"
            . " VALUES ('0193a7c0-0000-7000-8000-000000000002', '0193a7c0-0000-7000-8000-000000000001', 'k', 'd', now())",
        );

        // Assert: the exception above is the assertion.
    }
}
