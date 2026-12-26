<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\MfaService;

use OwnPass\Auth\MfaService;
use OwnPass\Auth\Totp;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(MfaService::class)]
#[CoversMethod(MfaService::class, 'begin')]
final class BeginTest extends SessionTestCase
{
    public function testReturnsASecretAndAnAuthenticatorUri(): void
    {
        // Arrange
        // (an account with a signed in device, from setUp)

        // Act
        $result = $this->mfa->begin($this->access, self::AUTH_KEY);

        // Assert
        self::assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $result['secret']);
        self::assertStringStartsWith('otpauth://totp/OwnPass%3Aalice%40example.com?secret=' . $result['secret'], $result['otpauthUri']);
    }

    public function testDoesNotTurnTheFactorOnByItself(): void
    {
        // Arrange
        $this->mfa->begin($this->access, self::AUTH_KEY);

        // Act
        $enabled = (bool) $this->scalar('SELECT mfa_enabled FROM accounts');

        // Assert
        self::assertFalse($enabled);
    }

    public function testIsRefusedWhenTheFactorIsAlreadyOn(): void
    {
        // Arrange
        $this->enableMfa();

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->begin($this->access, self::AUTH_KEY));

        // Assert
        self::assertSame(409, $problem->status);
    }

    public function testAWrongPasswordStartsNothing(): void
    {
        // Arrange
        $wrong = str_repeat('A', 43);

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->begin($this->access, $wrong));

        // Assert
        self::assertSame(401, $problem->status);
        self::assertNull($this->scalar('SELECT totp_pending_secret FROM accounts'));
    }
}
