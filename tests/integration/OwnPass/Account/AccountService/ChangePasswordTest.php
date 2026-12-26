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
#[CoversMethod(AccountService::class, 'changePassword')]
final class ChangePasswordTest extends SessionTestCase
{
    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = new AccountService($this->db, $this->login, new RateLimiter($this->db), new SecurityNotices($this->recordingMailer()));
    }

    private const NEW_KEY = 'BBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBBB';

    /** @return array{version: int, algorithm: string, memoryKiB: int, iterations: int, parallelism: int, salt: string} */
    private function newKdf(): array
    {
        $kdf = ValidateTest::validBody()['kdf'];
        $kdf['salt'] = str_repeat('ab', 16);

        return $kdf;
    }

    public function testTheNewAuthKeyLogsInAndTheOldOneNoLonger(): void
    {
        // Arrange
        $this->accounts->changePassword($this->access, self::AUTH_KEY, $this->newKdf(), self::NEW_KEY, self::enc('C'));

        // Act
        $with = $this->login->login('alice@example.com', self::NEW_KEY, 'control-panel', $this->deviceToken, '10.0.0.1');
        $without = $this->problemOf(fn () => $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $this->deviceToken, '10.0.0.1'));

        // Assert
        self::assertSame('authenticated', $with['status']);
        self::assertSame(401, $without->status);
    }

    public function testStoresTheNewKdfAndProtectedVaultKey(): void
    {
        // Arrange
        $kdf = $this->newKdf();

        // Act
        $this->accounts->changePassword($this->access, self::AUTH_KEY, $kdf, self::NEW_KEY, self::enc('C'));

        // Assert
        $keys = $this->accounts->keys($this->access);
        self::assertSame($kdf, $keys['kdf']);
        self::assertSame(self::enc('C'), $keys['protectedVaultKey']);
    }

    public function testEndsEveryOtherSessionAndKeepsTheCurrentOne(): void
    {
        // Arrange
        $other = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $this->deviceToken, '10.0.0.1');

        // Act
        $this->accounts->changePassword($this->access, self::AUTH_KEY, $this->newKdf(), self::NEW_KEY, self::enc('C'));

        // Assert
        $problem = $this->problemOf(fn () => $this->authenticate($other['session']['accessToken'], 'access'));
        self::assertSame(401, $problem->status);
        self::assertSame($this->access->accountId, $this->authenticate($this->accessToken, 'access')->accountId);
    }

    public function testAWrongCurrentKeyChangesNothing(): void
    {
        // Arrange
        $before = $this->row('SELECT auth_verifier, protected_vault_key FROM accounts');

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->changePassword($this->access, self::NEW_KEY, $this->newKdf(), self::NEW_KEY, self::enc('C')));

        // Assert
        self::assertSame(401, $problem->status);
        self::assertSame($before, $this->row('SELECT auth_verifier, protected_vault_key FROM accounts'));
    }
}
