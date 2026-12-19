<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Auth\LogMailer;

use OwnPass\Auth\LogMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(LogMailer::class)]
#[CoversMethod(LogMailer::class, 'send')]
final class SendTest extends TestCase
{
    public function testItLogsTheRecipientAndSubjectButNeverTheBody(): void
    {
        // Arrange
        $lines = [];
        $mailer = new LogMailer(function (string $line) use (&$lines): void {
            $lines[] = $line;
        });

        // Act
        $mailer->send('ann@example.com', 'Your activation code', 'The code is 87654321.');

        // Assert
        self::assertCount(1, $lines);
        self::assertStringContainsString('ann@example.com', $lines[0]);
        self::assertStringContainsString('Your activation code', $lines[0]);
        self::assertStringNotContainsString('87654321', $lines[0]);
    }
}
