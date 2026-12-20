<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Account\AccountService;

use OwnPass\Account\AccountService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Tests\Integration\SessionTestCase;
use OwnPass\Tests\Unit\OwnPass\Account\RegisterRequestValidator\ValidateTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(AccountService::class)]
#[CoversMethod(AccountService::class, 'update')]
final class UpdateTest extends SessionTestCase
{
    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = new AccountService($this->db, $this->login, new RateLimiter($this->db));
    }

    public function testChangesTheNameAndKeepsTheEmail(): void
    {
        // Arrange
        // (alice@example.com from setUp)

        // Act
        $account = $this->accounts->update($this->access, 'Alice B', null);

        // Assert
        self::assertSame('Alice B', $account['name']);
        self::assertSame('alice@example.com', $account['email']);
    }

    public function testChangesTheEmailAndNoKeyOrSalt(): void
    {
        // Arrange
        $before = $this->scalar('SELECT CAST(kdf AS TEXT) || auth_verifier || protected_vault_key FROM accounts');

        // Act
        $account = $this->accounts->update($this->access, null, 'alice@new.example.com');

        // Assert
        self::assertSame('alice@new.example.com', $account['email']);
        self::assertSame($before, $this->scalar('SELECT CAST(kdf AS TEXT) || auth_verifier || protected_vault_key FROM accounts'));
    }

    public function testAnEmailOfAnotherAccountIsRefusedWhateverTheCase(): void
    {
        // Arrange
        $this->foreignAccount();

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->update($this->access, null, 'BOB@example.com'));

        // Assert
        self::assertSame(409, $problem->status);
        self::assertSame('already_exists', $problem->problemCode);
    }
}
