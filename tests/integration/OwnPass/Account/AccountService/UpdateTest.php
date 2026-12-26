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
#[CoversMethod(AccountService::class, 'update')]
final class UpdateTest extends SessionTestCase
{
    private AccountService $accounts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->accounts = new AccountService($this->db, $this->login, new RateLimiter($this->db), new SecurityNotices($this->recordingMailer()));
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
        $before = $this->row('SELECT kdf, auth_verifier, protected_vault_key FROM accounts');

        // Act
        $account = $this->accounts->update($this->access, null, 'alice@new.example.com', self::AUTH_KEY);

        // Assert
        self::assertSame('alice@new.example.com', $account['email']);
        self::assertSame($before, $this->row('SELECT kdf, auth_verifier, protected_vault_key FROM accounts'));
    }

    public function testAnEmailOfAnotherAccountIsRefusedWhateverTheCase(): void
    {
        // Arrange
        $this->foreignAccount();

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->update($this->access, null, 'BOB@example.com', self::AUTH_KEY));

        // Assert
        self::assertSame(409, $problem->status);
        self::assertSame('already_exists', $problem->problemCode);
    }

    public function testChangingTheEmailWithoutThePasswordIsRefused(): void
    {
        // Arrange
        // (alice@example.com from setUp)

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->update($this->access, null, 'thief@example.com'));

        // Assert
        self::assertSame(400, $problem->status);
        self::assertSame('alice@example.com', $this->scalar('SELECT email FROM accounts'));
    }

    public function testAWrongPasswordDoesNotChangeTheEmail(): void
    {
        // Arrange
        $wrong = str_repeat('A', 43);

        // Act
        $problem = $this->problemOf(fn () => $this->accounts->update($this->access, null, 'thief@example.com', $wrong));

        // Assert
        self::assertSame(401, $problem->status);
        self::assertSame('alice@example.com', $this->scalar('SELECT email FROM accounts'));
    }

    public function testChangingTheEmailMailsTheOwner(): void
    {
        // Arrange
        $sent = \count($this->mails);

        // Act
        $this->accounts->update($this->access, null, 'alice@new.example.com', self::AUTH_KEY);

        // Assert
        self::assertCount($sent + 1, $this->mails);
        self::assertStringContainsString('alice@new.example.com', $this->mails[$sent]);
    }

    public function testWebsiteIconsAreOnUntilTurnedOffWithoutThePassword(): void
    {
        // Arrange
        $before = $this->accounts->get($this->access)['websiteIcons'];

        // Act
        $account = $this->accounts->update($this->access, null, null, null, false);

        // Assert
        self::assertTrue($before);
        self::assertFalse($account['websiteIcons']);
    }
}
