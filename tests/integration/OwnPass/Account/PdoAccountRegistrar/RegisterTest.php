<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Account\PdoAccountRegistrar;

use Doctrine\DBAL\Connection;
use OwnPass\Account\PdoAccountRegistrar;
use OwnPass\Account\RegisterRequestValidator;
use OwnPass\Http\ProblemException;
use OwnPass\Tests\Unit\OwnPass\Account\RegisterRequestValidator\ValidateTest;
use OwnPass\Database\ConnectionFactory;
use OwnPass\Database\Migrations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

/** Integration test: needs the `db` service, and works in a scratch schema. */
#[CoversClass(PdoAccountRegistrar::class)]
#[CoversMethod(PdoAccountRegistrar::class, 'register')]
final class RegisterTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $this->db = ConnectionFactory::fromEnvironment();
        $this->db->executeStatement('DROP SCHEMA IF EXISTS register_test CASCADE; CREATE SCHEMA register_test; SET search_path TO register_test, public');
        Migrations::migrate($this->db);
    }

    protected function tearDown(): void
    {
        $this->db->executeStatement('SET search_path TO public; DROP SCHEMA IF EXISTS register_test CASCADE');
    }

    public function testTheFirstAccountBecomesAnAdministratorAndStoresOnlyHashes(): void
    {
        // Arrange
        $registrar = new PdoAccountRegistrar($this->db);
        $data = $this->data([]);

        // Act
        $account = $registrar->register($data);

        // Assert
        self::assertSame('admin', $account['role']);
        $row = $this->db->fetchAssociative('SELECT auth_verifier FROM accounts');
        self::assertIsArray($row);
        self::assertStringStartsWith('$argon2id$', $row['auth_verifier']);
        self::assertTrue(password_verify($data->authKey, $row['auth_verifier']));
    }

    public function testASecondRegistrationWithoutInvitationIsClosed(): void
    {
        // Arrange
        $registrar = new PdoAccountRegistrar($this->db);
        $registrar->register($this->data([]));

        // Act
        $problem = $this->problemOf($registrar, $this->data(['accountId' => '0193a7c0-0000-7000-8000-000000000009', 'email' => 'b@example.com']));

        // Assert
        self::assertSame(403, $problem->status);
        self::assertSame('registration_closed', $problem->problemCode);
    }

    public function testAnInvitationGivesNameEmailAndRoleAndWorksOnce(): void
    {
        // Arrange
        $registrar = new PdoAccountRegistrar($this->db);
        $registrar->register($this->data([]));
        $token = str_repeat('t', 40);
        $this->db->executeStatement(
            "INSERT INTO invitations (id, email, name, role, token_hash, expires_at)"
            . " VALUES ('0193a7c0-0000-7000-8000-0000000000a1', 'bob@example.com', 'Bob', 'user', ?, now() + interval '1 day')",
            [hash('sha256', $token)],
        );
        $invited = $this->data(['accountId' => '0193a7c0-0000-7000-8000-000000000002', 'email' => 'ignored@example.com', 'name' => 'Ignored', 'invitationToken' => $token]);

        // Act
        $account = $registrar->register($invited);
        $again = $this->problemOf($registrar, $this->data(['accountId' => '0193a7c0-0000-7000-8000-000000000003', 'invitationToken' => $token]));

        // Assert
        self::assertSame(['bob@example.com', 'Bob', 'user'], [$account['email'], $account['name'], $account['role']]);
        self::assertSame('registration_closed', $again->problemCode);
    }

    public function testAnAccountIdThatAlreadyExistsIsAConflict(): void
    {
        // Arrange
        $registrar = new PdoAccountRegistrar($this->db);
        $registrar->register($this->data([]));
        $token = str_repeat('u', 40);
        $this->db->executeStatement(
            "INSERT INTO invitations (id, email, name, role, token_hash, expires_at)"
            . " VALUES ('0193a7c0-0000-7000-8000-0000000000a2', 'carol@example.com', 'Carol', 'user', ?, now() + interval '1 day')",
            [hash('sha256', $token)],
        );

        // Act
        $problem = $this->problemOf($registrar, $this->data(['invitationToken' => $token]));

        // Assert
        self::assertSame(409, $problem->status);
        self::assertSame('already_exists', $problem->problemCode);
    }

    /** @param array<string, mixed> $overrides */
    private function data(array $overrides): \OwnPass\Account\RegisterData
    {
        return (new RegisterRequestValidator())->validate($overrides + ValidateTest::validBody());
    }

    private function problemOf(PdoAccountRegistrar $registrar, \OwnPass\Account\RegisterData $data): ProblemException
    {
        try {
            $registrar->register($data);
        } catch (ProblemException $e) {
            return $e;
        }
        self::fail('A ProblemException was expected');
    }
}
