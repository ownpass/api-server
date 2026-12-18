<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Database\Migrator;

use OwnPass\Database\Migrator;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

/** Integration test: needs the `db` service, and works in a scratch schema. */
#[CoversClass(Migrator::class)]
#[CoversMethod(Migrator::class, 'migrate')]
final class MigrateTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO(
            (string) getenv('DATABASE_URL'),
            (string) getenv('DATABASE_USER'),
            (string) getenv('DATABASE_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $this->pdo->exec('DROP SCHEMA IF EXISTS migrate_test CASCADE; CREATE SCHEMA migrate_test; SET search_path TO migrate_test, public');
    }

    protected function tearDown(): void
    {
        $this->pdo->exec('SET search_path TO public; DROP SCHEMA IF EXISTS migrate_test CASCADE');
    }

    public function testAppliesTheRealSchemaOnceAndSecondRunDoesNothing(): void
    {
        // Arrange
        $migrator = new Migrator($this->pdo, __DIR__ . '/../../../../../migrations');

        // Act
        $first = $migrator->migrate();
        $second = $migrator->migrate();

        // Assert
        self::assertSame(['001_initial.sql', '002_auth.sql', '003_totp.sql', '004_sync.sql'], $first);
        self::assertSame([], $second);
    }

    public function testTombstoneMustHaveNoCiphertext(): void
    {
        // Arrange
        (new Migrator($this->pdo, __DIR__ . '/../../../../../migrations'))->migrate();
        $this->pdo->exec(
            "INSERT INTO accounts (id, email, name, role, status, kdf, auth_verifier, protected_vault_key, public_key,"
            . " encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key)"
            . " VALUES ('0193a7c0-0000-7000-8000-000000000001', 'a@example.com', 'A', 'admin', 'active', '{}', 'x', 'x', 'x', 'x', 'x', 'x')",
        );

        // Act
        $this->expectException(\PDOException::class);
        $this->pdo->exec(
            "INSERT INTO records (id, owner_id, key, data, deleted_at)"
            . " VALUES ('0193a7c0-0000-7000-8000-000000000002', '0193a7c0-0000-7000-8000-000000000001', 'k', 'd', now())",
        );

        // Assert: the exception above is the assertion.
    }
}
