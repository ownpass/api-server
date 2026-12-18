<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Auth\Totp;

use OwnPass\Auth\Totp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(Totp::class)]
#[CoversMethod(Totp::class, 'verify')]
final class VerifyTest extends TestCase
{
    private const NOW = 1111111109;

    public function testReturnsTheStepOfACurrentCode(): void
    {
        // Arrange
        $secret = Totp::base32Encode('12345678901234567890');

        // Act
        $step = Totp::verify($secret, '081804', self::NOW, null);

        // Assert
        self::assertSame(intdiv(self::NOW, 30), $step);
    }

    public function testAcceptsOneStepOfClockDrift(): void
    {
        // Arrange
        $secret = Totp::base32Encode('12345678901234567890');
        $previous = Totp::code($secret, intdiv(self::NOW, 30) - 1);

        // Act
        $step = Totp::verify($secret, $previous, self::NOW, null);

        // Assert
        self::assertSame(intdiv(self::NOW, 30) - 1, $step);
    }

    public function testRefusesACodeTwoStepsOld(): void
    {
        // Arrange
        $secret = Totp::base32Encode('12345678901234567890');
        $old = Totp::code($secret, intdiv(self::NOW, 30) - 2);

        // Act
        $step = Totp::verify($secret, $old, self::NOW, null);

        // Assert
        self::assertNull($step);
    }

    public function testRefusesACodeThatWasAlreadyUsed(): void
    {
        // Arrange
        $secret = Totp::base32Encode('12345678901234567890');
        $used = intdiv(self::NOW, 30);

        // Act
        $step = Totp::verify($secret, '081804', self::NOW, $used);

        // Assert
        self::assertNull($step);
    }

    public function testRefusesAMalformedCode(): void
    {
        // Arrange
        $secret = Totp::base32Encode('12345678901234567890');

        // Act
        $step = Totp::verify($secret, '08180', self::NOW, null);

        // Assert
        self::assertNull($step);
    }
}
