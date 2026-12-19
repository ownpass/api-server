<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Auth\SmtpMailer;

use OwnPass\Auth\SmtpMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

#[CoversClass(SmtpMailer::class)]
#[CoversMethod(SmtpMailer::class, 'send')]
final class SendTest extends TestCase
{
    public function testItHandsAPlainTextMessageToTheTransport(): void
    {
        // Arrange
        $sent = [];
        $transport = new class ($sent) implements MailerInterface {
            /** @param list<RawMessage> $sent */
            public function __construct(public array &$sent)
            {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };
        $mailer = new SmtpMailer($transport, 'OwnPass <no-reply@ownpass.test>');

        // Act
        $mailer->send('ann@example.com', 'Your code', 'The code is 1234.', '1234');

        // Assert
        self::assertCount(1, $sent);
        $text = $sent[0]->toString();
        self::assertStringContainsString('To: ann@example.com', $text);
        self::assertStringContainsString('Subject: Your code', $text);
        self::assertStringContainsString('The code is 1234.', $text);
    }

    public function testItSendsAStyledHtmlPartWithTheLogoEmbedded(): void
    {
        // Arrange
        $sent = [];
        $transport = new class ($sent) implements MailerInterface {
            /** @param list<RawMessage> $sent */
            public function __construct(public array &$sent)
            {
            }

            public function send(RawMessage $message, ?Envelope $envelope = null): void
            {
                $this->sent[] = $message;
            }
        };
        $mailer = new SmtpMailer($transport, 'OwnPass <no-reply@ownpass.test>');

        // Act
        $mailer->send('ann@example.com', 'Your code', 'The code is 1234.', '1234');

        // Assert
        $message = $sent[0];
        self::assertInstanceOf(Email::class, $message);
        self::assertStringContainsString('1234</p>', (string) $message->getHtmlBody());
        self::assertCount(1, $message->getAttachments());
        self::assertSame('The code is 1234.', $message->getTextBody());
    }
}
