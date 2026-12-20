<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Directory\DirectoryService;

use OwnPass\Database\Text;
use OwnPass\Directory\DirectoryService;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(DirectoryService::class)]
#[CoversMethod(DirectoryService::class, 'search')]
final class SearchTest extends SessionTestCase
{
    private DirectoryService $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = new DirectoryService($this->db);
        $this->foreignAccount();
    }

    private function addAccount(string $id, string $name, string $email, string $status = 'active'): void
    {
        $this->db->executeStatement(
            "INSERT INTO accounts (id, name, name_key, email, email_key, role, status, kdf, auth_verifier, protected_vault_key, public_key,"
            . " encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key)"
            . " SELECT ?, ?, ?, ?, ?, 'user', ?, kdf, auth_verifier, protected_vault_key, public_key,"
            . " encrypted_private_key, recovery_auth_verifier, recovery_protected_vault_key FROM accounts WHERE email = 'alice@example.com'",
            [$id, $name, Text::key($name), $email, Text::key($email), $status],
        );
    }

    public function testListsActiveAccountsWithTheirPublicKeyButNeverTheCaller(): void
    {
        // Arrange
        $this->addAccount('0193a7c0-0000-7000-8000-00000000c0c0', 'Carol', 'carol@example.com');
        $this->addAccount('0193a7c0-0000-7000-8000-00000000d0d0', 'Dave', 'dave@example.com', 'inactive');

        // Act
        $page = $this->directory->search($this->access, null, 50, null);

        // Assert
        self::assertSame(['Bob', 'Carol'], array_column($page['items'], 'name'));
        self::assertSame(['id', 'name', 'email', 'publicKey'], array_keys($page['items'][0]));
        self::assertNull($page['nextCursor']);
    }

    public function testFiltersOnNameOrEmailIgnoringCase(): void
    {
        // Arrange
        $this->addAccount('0193a7c0-0000-7000-8000-00000000c0c0', 'Carol', 'carol@example.com');

        // Act
        $byName = $this->directory->search($this->access, 'CAR', 50, null);
        $byEmail = $this->directory->search($this->access, 'bob@', 50, null);

        // Assert
        self::assertSame(['Carol'], array_column($byName['items'], 'name'));
        self::assertSame(['Bob'], array_column($byEmail['items'], 'name'));
    }

    public function testAPercentSignInTheQueryIsNotAWildcard(): void
    {
        // Arrange
        $query = '%';

        // Act
        $page = $this->directory->search($this->access, $query, 50, null);

        // Assert
        self::assertSame([], $page['items']);
    }

    public function testPagesWithACursor(): void
    {
        // Arrange
        $this->addAccount('0193a7c0-0000-7000-8000-00000000c0c0', 'Carol', 'carol@example.com');

        // Act
        $first = $this->directory->search($this->access, null, 1, null);
        $second = $this->directory->search($this->access, null, 1, $first['nextCursor']);

        // Assert
        self::assertSame(['Bob'], array_column($first['items'], 'name'));
        self::assertNotNull($first['nextCursor']);
        self::assertSame(['Carol'], array_column($second['items'], 'name'));
        self::assertNull($second['nextCursor']);
    }
}
