<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Auth\SecurityNotices;

use OwnPass\Auth\Mailer;
use OwnPass\Auth\SecurityNotices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(SecurityNotices::class)]
#[CoversMethod(SecurityNotices::class, 'tell')]
final class TellTest extends TestCase
{
    public function testMailsWhatHappenedAndWhatToDo(): void
    {
        // Arrange
        $mailer = $this->createMock(Mailer::class);

        // Assert
        $mailer->expects(self::once())->method('send')
            ->with('alice@example.com', 'Subject', self::stringContains("It happened.\nIf this was not you"));

        // Act
        (new SecurityNotices($mailer))->tell('alice@example.com', 'Subject', 'It happened.');
    }

    public function testAMailThatCannotBeSentDoesNotFail(): void
    {
        // Arrange
        $mailer = $this->createStub(Mailer::class);
        $mailer->method('send')->willThrowException(new \RuntimeException('down'));
        $log = ini_set('error_log', '/dev/null');
        $this->expectNotToPerformAssertions();

        // Act
        (new SecurityNotices($mailer))->tell('alice@example.com', 'Subject', 'It happened.');

        ini_set('error_log', (string) $log);
    }
}
