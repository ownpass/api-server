<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Account\AccountService;

use OwnPass\Auth\SecurityNotices;
use OwnPass\Account\AccountService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Tests\Integration\SessionTestCase;
use OwnPass\Tests\Unit\OwnPass\Account\RegisterRequestValidator\ValidateTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(AccountService::class)]
#[CoversMethod(AccountService::class, 'replaceRecoveryKey')]
final class ReplaceRecoveryKeyTest extends SessionTestCase
{
    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = new AccountService($this->db, $this->login, new RateLimiter($this->db), new SecurityNotices($this->recordingMailer()));
    }

    private const RECOVERY_KEY = 'CCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCCC';

    public function testStoresTheNewWrappedVaultKeyAndAHashOfTheNewRecoveryAuthKey(): void
    {
        // Arrange
        // (the account of setUp has a recovery key from registration)

        // Act
        $this->accounts->replaceRecoveryKey($this->access, self::AUTH_KEY, self::RECOVERY_KEY, self::enc('D'));

        // Assert
        self::assertSame(self::enc('D'), $this->scalar('SELECT recovery_protected_vault_key FROM accounts'));
        $hash = (string) $this->scalar('SELECT recovery_auth_verifier FROM accounts');
        self::assertTrue(password_verify(self::RECOVERY_KEY, $hash));
        self::assertNotSame(self::RECOVERY_KEY, $hash);
    }

    public function testTheOldRecoveryAuthKeyStopsWorking(): void
    {
        // Arrange
        $old = ValidateTest::validBody()['recoveryAuthKey'];
        self::assertTrue(password_verify($old, (string) $this->scalar('SELECT recovery_auth_verifier FROM accounts')));

        // Act
        $this->accounts->replaceRecoveryKey($this->access, self::AUTH_KEY, self::RECOVERY_KEY, self::enc('D'));

        // Assert
        self::assertFalse(password_verify($old, (string) $this->scalar('SELECT recovery_auth_verifier FROM accounts')));
    }

    public function testAWrongCurrentKeyChangesNothing(): void
    {
        // Arrange
        $before = $this->row('SELECT recovery_auth_verifier, recovery_protected_vault_key FROM accounts');

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->replaceRecoveryKey($this->access, self::RECOVERY_KEY, self::RECOVERY_KEY, self::enc('D')));

        // Assert
        self::assertSame(401, $problem->status);
        self::assertSame($before, $this->row('SELECT recovery_auth_verifier, recovery_protected_vault_key FROM accounts'));
    }
}
