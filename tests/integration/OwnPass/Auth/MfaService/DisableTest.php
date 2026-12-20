<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\MfaService;

use OwnPass\Auth\MfaService;
use OwnPass\Auth\Totp;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(MfaService::class)]
#[CoversMethod(MfaService::class, 'disable')]
final class DisableTest extends SessionTestCase
{
    public function testTheRightAuthKeyTurnsTheFactorOffAndRemovesTheBackupCodes(): void
    {
        // Arrange
        $this->enableMfa();

        // Act
        $this->mfa->disable($this->access, self::AUTH_KEY);

        // Assert
        self::assertFalse((bool) $this->scalar('SELECT mfa_enabled FROM accounts'));
        self::assertSame(0, $this->scalar('SELECT count(*) FROM totp_backup_codes'));
    }

    public function testAWrongAuthKeyLeavesTheFactorOn(): void
    {
        // Arrange
        $this->enableMfa();
        $wrong = str_repeat('A', 43);

        // Act
        $problem = $this->problemOf(fn () => $this->mfa->disable($this->access, $wrong));

        // Assert
        self::assertSame(401, $problem->status);
        self::assertTrue((bool) $this->scalar('SELECT mfa_enabled FROM accounts'));
    }
}
