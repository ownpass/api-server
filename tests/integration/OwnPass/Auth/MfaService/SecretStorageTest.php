<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\MfaService;

use OwnPass\Auth\SecurityNotices;
use OwnPass\Auth\MfaService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Auth\SecretBox;
use OwnPass\Auth\Totp;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(MfaService::class)]
#[CoversMethod(MfaService::class, 'begin')]
#[CoversMethod(MfaService::class, 'confirm')]
#[CoversMethod(MfaService::class, 'verifyLogin')]
final class SecretStorageTest extends SessionTestCase
{
    private MfaService $sealed;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sealed = new MfaService($this->db, $this->login, new RateLimiter($this->db), new SecurityNotices($this->recordingMailer()), box: new SecretBox('a-server-secret-of-at-least-32-characters'));
    }

    public function testTheStoredSecretsAreEncryptedAndTheSetupStillConfirms(): void
    {
        // Arrange
        $begin = $this->sealed->begin($this->access, self::AUTH_KEY);

        // Act
        $pendingStored = (string) $this->scalar('SELECT totp_pending_secret FROM accounts');
        $this->sealed->confirm($this->access, Totp::code($begin['secret'], intdiv(time(), Totp::PERIOD)));

        // Assert
        self::assertStringStartsWith('enc1:', $pendingStored);
        self::assertStringNotContainsString($begin['secret'], $pendingStored);
        self::assertStringStartsWith('enc1:', (string) $this->scalar('SELECT totp_secret FROM accounts'));
        self::assertTrue((bool) $this->scalar('SELECT mfa_enabled FROM accounts'));
    }

    public function testALoginWithAnEncryptedSecretAcceptsTheRightCode(): void
    {
        // Arrange
        $begin = $this->sealed->begin($this->access, self::AUTH_KEY);
        $this->sealed->confirm($this->access, Totp::code($begin['secret'], intdiv(time(), Totp::PERIOD)));
        $pending = $this->pendingMfa();

        // Act
        $result = $this->sealed->verifyLogin($pending, $this->nextCode($begin['secret']), '10.0.0.1');

        // Assert
        self::assertSame('authenticated', $result['status']);
    }

    public function testASecretStoredBeforeEncryptionWasOnStillWorks(): void
    {
        // Arrange
        $mfa = $this->enableMfa();
        $pending = $this->pendingMfa();

        // Act
        $result = $this->sealed->verifyLogin($pending, $this->nextCode($mfa['secret']), '10.0.0.1');

        // Assert
        self::assertSame('authenticated', $result['status']);
    }
}
