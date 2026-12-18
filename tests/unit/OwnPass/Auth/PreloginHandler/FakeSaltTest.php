<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Auth\PreloginHandler;

use OwnPass\Auth\PreloginHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(PreloginHandler::class)]
#[CoversMethod(PreloginHandler::class, 'fakeSalt')]
final class FakeSaltTest extends TestCase
{
    public function testIsDeterministicSixteenBytesOfHexAndIgnoresCase(): void
    {
        // Arrange
        $secret = str_repeat('s', 32);

        // Act
        $a = PreloginHandler::fakeSalt($secret, 'Alice@Example.com');
        $b = PreloginHandler::fakeSalt($secret, 'alice@example.com');

        // Assert
        self::assertSame($a, $b);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $a);
    }

    public function testDiffersPerEmailAndPerSecret(): void
    {
        // Arrange
        $secret = str_repeat('s', 32);

        // Act
        $other = PreloginHandler::fakeSalt($secret, 'bob@example.com');
        $differentSecret = PreloginHandler::fakeSalt(str_repeat('t', 32), 'alice@example.com');

        // Assert
        self::assertNotSame(PreloginHandler::fakeSalt($secret, 'alice@example.com'), $other);
        self::assertNotSame(PreloginHandler::fakeSalt($secret, 'alice@example.com'), $differentSecret);
    }
}
