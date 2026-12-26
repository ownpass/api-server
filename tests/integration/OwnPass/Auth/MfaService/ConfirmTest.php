<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\MfaService;

use OwnPass\Auth\MfaService;
use OwnPass\Auth\Totp;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(MfaService::class)]
#[CoversMethod(MfaService::class, 'confirm')]
final class ConfirmTest extends SessionTestCase
{
    public function testARightCodeTurnsTheFactorOnAndReturnsTenBackupCodes(): void
    {
        // Arrange
        $begin = $this->mfa->begin($this->access, self::AUTH_KEY);

        // Act
        $result = $this->mfa->confirm($this->access, Totp::code($begin['secret'], intdiv(time(), Totp::PERIOD)));

        // Assert
        self::assertCount(10, $result['backupCodes']);
        self::assertMatchesRegularExpression('/^[A-Z2-7]{5}-[A-Z2-7]{5}$/', $result['backupCodes'][0]);
        self::assertTrue((bool) $this->scalar('SELECT mfa_enabled FROM accounts'));
    }

    public function testAWrongCodeIsRefusedAndTheFactorStaysOff(): void
    {
        // Arrange
        $begin = $this->mfa->begin($this->access, self::AUTH_KEY);
        $wrong = Totp::code($begin['secret'], intdiv(time(), Totp::PERIOD) + 10);

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->confirm($this->access, $wrong));

        // Assert
        self::assertSame(400, $problem->status);
        self::assertFalse((bool) $this->scalar('SELECT mfa_enabled FROM accounts'));
    }

    public function testWithoutABeginTheCodeIsRefused(): void
    {
        // Arrange
        // (no begin call)

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->confirm($this->access, '123456'));

        // Assert
        self::assertSame(400, $problem->status);
    }

    public function testStoresOnlyHashesOfTheBackupCodes(): void
    {
        // Arrange
        $result = $this->enableMfa();

        // Act
        $stored = $this->hashes();

        // Assert
        self::assertCount(10, $stored);
        self::assertNotContains(str_replace('-', '', $result['backupCodes'][0]), $stored);
    }
}
