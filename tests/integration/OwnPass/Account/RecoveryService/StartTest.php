<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Account\RecoveryService;

use OwnPass\Account\RecoveryService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(RecoveryService::class)]
#[CoversMethod(RecoveryService::class, 'start')]
final class StartTest extends SessionTestCase
{
    private RecoveryService $recovery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recovery = new RecoveryService($this->db, new RateLimiter($this->db), $this->mfa, $this->recordingMailer());
    }

    public function testARightProofReturnsTheWrappedVaultKey(): void
    {
        // Arrange
        $expected = $this->scalar("SELECT recovery_protected_vault_key FROM accounts WHERE email = 'alice@example.com'");

        // Act
        $result = $this->recovery->start('alice@example.com', self::AUTH_KEY, '10.0.0.1');

        // Assert
        self::assertSame($this->access->accountId, $result['accountId']);
        self::assertSame($expected, $result['recoveryProtectedVaultKey']);
    }

    public function testAWrongProofAndAnUnknownEmailAnswerTheSame(): void
    {
        // Arrange
        $wrong = str_repeat('A', 43);

        // Act
        $badProof = $this->problemOf(fn () => $this->recovery->start('alice@example.com', $wrong, '10.0.0.1'));
        $unknown = $this->problemOf(fn () => $this->recovery->start('nobody@example.com', $wrong, '10.0.0.1'));

        // Assert
        self::assertSame(401, $badProof->status);
        self::assertSame($badProof->status, $unknown->status);
        self::assertSame($badProof->problemCode, $unknown->problemCode);
        self::assertSame($badProof->title, $unknown->title);
    }

    public function testAnInactiveAccountAnswersLikeAnUnknownOne(): void
    {
        // Arrange
        $this->db->executeStatement("UPDATE accounts SET status = 'inactive'");

        // Act
        $problem = $this->problemOf(fn () => $this->recovery->start('alice@example.com', self::AUTH_KEY, '10.0.0.1'));

        // Assert
        self::assertSame(401, $problem->status);
    }

    public function testGuessingIsRateLimitedPerEmail(): void
    {
        // Arrange
        $wrong = str_repeat('A', 43);
        for ($i = 0; $i < 5; $i++) {
            $this->problemOf(fn () => $this->recovery->start('alice@example.com', $wrong, '10.0.0.' . $i));
        }

        // Act
        $problem = $this->problemOf(fn () => $this->recovery->start('alice@example.com', self::AUTH_KEY, '10.0.0.9'));

        // Assert
        self::assertSame(429, $problem->status);
        self::assertArrayHasKey('Retry-After', $problem->headers);
    }
}
