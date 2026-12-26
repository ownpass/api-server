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
#[CoversMethod(AccountService::class, 'keys')]
final class KeysTest extends SessionTestCase
{
    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = new AccountService($this->db, $this->login, new RateLimiter($this->db), new SecurityNotices($this->recordingMailer()));
    }

    public function testReturnsTheWrappedKeysOfTheAccount(): void
    {
        // Arrange
        $body = ValidateTest::validBody();

        // Act
        $keys = $this->accounts->keys($this->access);

        // Assert
        self::assertSame($body['protectedVaultKey'], $keys['protectedVaultKey']);
        self::assertSame($body['publicKey'], $keys['publicKey']);
        self::assertSame($body['encryptedPrivateKey'], $keys['encryptedPrivateKey']);
        self::assertSame($body['kdf'], $keys['kdf']);
        self::assertSame($this->access->accountId, $keys['accountId']);
    }

    public function testNeverContainsAnythingTheServerKeepsSecret(): void
    {
        // Arrange
        // (an account with recovery material)

        // Act
        $keys = $this->accounts->keys($this->access);

        // Assert
        self::assertSame(['accountId', 'kdf', 'protectedVaultKey', 'publicKey', 'encryptedPrivateKey'], array_keys($keys));
    }
}
