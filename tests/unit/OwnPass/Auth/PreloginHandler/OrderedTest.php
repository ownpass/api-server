<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Auth\PreloginHandler;

use OwnPass\Auth\PreloginHandler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(PreloginHandler::class)]
#[CoversMethod(PreloginHandler::class, 'ordered')]
final class OrderedTest extends TestCase
{
    public function testKeysComeInTheFixedOrderWhateverTheStoredOrderIs(): void
    {
        // Arrange
        $stored = ['salt' => 'aa', 'parallelism' => 1, 'iterations' => 3, 'memoryKiB' => 65536, 'algorithm' => 'argon2id', 'version' => 1];

        // Act
        $ordered = PreloginHandler::ordered($stored);

        // Assert
        self::assertSame(['version', 'algorithm', 'memoryKiB', 'iterations', 'parallelism', 'salt'], array_keys($ordered));
    }
}
