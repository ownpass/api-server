<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Account\RecoveryService;

use OwnPass\Account\RecoveryService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(RecoveryService::class)]
#[CoversMethod(RecoveryService::class, 'reset')]
final class ResetTest extends SessionTestCase
{
    private const NEW_KEY = 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';
    private const KDF = ['version' => 1, 'algorithm' => 'argon2id', 'memoryKiB' => 19456, 'iterations' => 2, 'parallelism' => 1, 'salt' => '00112233445566778899aabbccddeeff'];

    private RecoveryService $recovery;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recovery = new RecoveryService($this->pdo, new RateLimiter($this->pdo), $this->mfa, $this->recordingMailer());
    }

    private function reset(?string $mfaCode = null, string $proof = self::AUTH_KEY): void
    {
        $this->recovery->reset('alice@example.com', $proof, $mfaCode, self::KDF, self::NEW_KEY, self::enc('W'), '10.0.0.1');
    }

    public function testReplacesTheLoginCredentials(): void
    {
        // Arrange
        $oldVerifier = $this->scalar('SELECT auth_verifier FROM accounts');

        // Act
        $this->reset();

        // Assert
        self::assertNotSame($oldVerifier, $this->scalar('SELECT auth_verifier FROM accounts'));
        self::assertTrue(password_verify(self::NEW_KEY, (string) $this->scalar('SELECT auth_verifier FROM accounts')));
        self::assertSame(self::enc('W'), $this->scalar('SELECT protected_vault_key FROM accounts'));
        self::assertSame('00112233445566778899aabbccddeeff', json_decode((string) $this->scalar('SELECT kdf FROM accounts'), true)['salt']);
    }

    public function testEndsEverySessionAndMailsTheOwner(): void
    {
        // Arrange
        $token = $this->accessToken;

        // Act
        $this->reset();

        // Assert
        self::assertSame(401, $this->problemOf(fn () => $this->authenticate($token, 'access'))->status);
        self::assertStringContainsString('reset', (string) end($this->mails));
    }

    public function testTheOldPasswordNoLongerLogsIn(): void
    {
        // Arrange
        $this->reset();

        // Act
        $problem = $this->problemOf(fn () => $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $this->deviceToken, '10.0.0.1'));

        // Assert
        self::assertSame(401, $problem->status);
    }

    public function testAWrongProofChangesNothing(): void
    {
        // Arrange
        $before = $this->scalar('SELECT auth_verifier FROM accounts');

        // Act
        $problem = $this->problemOf(fn () => $this->reset(null, str_repeat('B', 43)));

        // Assert
        self::assertSame(401, $problem->status);
        self::assertSame($before, $this->scalar('SELECT auth_verifier FROM accounts'));
    }

    public function testAnAccountWithASecondFactorNeedsAValidCode(): void
    {
        // Arrange
        $mfa = $this->enableMfa();
        $before = $this->scalar('SELECT auth_verifier FROM accounts');

        // Act
        $without = $this->problemOf(fn () => $this->reset());
        $wrong = $this->problemOf(fn () => $this->reset('000000'));
        $this->reset($this->nextCode($mfa['secret']));

        // Assert
        self::assertSame(401, $without->status);
        self::assertSame(401, $wrong->status);
        self::assertNotSame($before, $this->scalar('SELECT auth_verifier FROM accounts'));
    }

    public function testABackupCodeWorksOnceAsTheSecondFactor(): void
    {
        // Arrange
        $mfa = $this->enableMfa();
        $this->reset($mfa['backupCodes'][0]);

        // Act
        $problem = $this->problemOf(fn () => $this->recovery->reset('alice@example.com', self::AUTH_KEY, $mfa['backupCodes'][0], self::KDF, self::NEW_KEY, self::enc('W'), '10.0.0.1'));

        // Assert
        self::assertSame(401, $problem->status);
    }

    public function testTheRecoveryKeyKeepsWorkingAfterAReset(): void
    {
        // Arrange
        $this->reset();

        // Act
        $result = $this->recovery->start('alice@example.com', self::AUTH_KEY, '10.0.0.1');

        // Assert
        self::assertSame($this->access->accountId, $result['accountId']);
    }
}
