<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Record\SyncCursor;

use OwnPass\Http\ProblemException;
use OwnPass\Record\SyncCursor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(SyncCursor::class)]
#[CoversMethod(SyncCursor::class, 'decode')]
final class DecodeTest extends TestCase
{
    public function testRoundTripsAPosition(): void
    {
        // Arrange
        $cursor = SyncCursor::encode(123456);

        // Act
        $seq = SyncCursor::decode($cursor);

        // Assert
        self::assertSame(123456, $seq);
    }

    public function testTheCursorIsOpaqueUrlSafeText(): void
    {
        // Arrange
        $seq = 99;

        // Act
        $cursor = SyncCursor::encode($seq);

        // Assert
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]+$/', $cursor);
    }

    public function testRefusesTextThatIsNotACursor(): void
    {
        // Arrange
        $text = 'hello';

        // Act
        $this->expectException(ProblemException::class);
        SyncCursor::decode($text);

        // Assert
    }
}
