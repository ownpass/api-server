<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Auth\MailTemplate;

use OwnPass\Auth\MailLink;
use OwnPass\Auth\MailTemplate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(MailTemplate::class)]
#[CoversMethod(MailTemplate::class, 'render')]
final class RenderTest extends TestCase
{
    public function testItShowsTheCodeLargeAndKeepsTheText(): void
    {
        // Arrange
        $body = 'Your activation code is 87654321. It is valid for 15 minutes.';

        // Act
        $html = MailTemplate::render('Your code', $body, '87654321', null, 'cid:logo');

        // Assert
        self::assertStringContainsString('<h1', $html);
        self::assertStringContainsString('letter-spacing:6px;color:' . MailTemplate::INK . ';">87654321</p>', $html);
        self::assertStringContainsString('It is valid for 15 minutes.', $html);
        self::assertStringContainsString('src="cid:logo"', $html);
    }

    public function testItTurnsALinkIntoAButtonAndDropsTheBareAddressFromTheText(): void
    {
        // Arrange
        $url = 'https://pass.example.com/register?invitation=abc123';
        $body = "Hello Sam,\n\nCreate your account here:\n$url\n";

        // Act
        $html = MailTemplate::render('Invitation', $body, null, new MailLink('Create your account', $url), 'cid:logo');

        // Assert
        self::assertStringContainsString('<a href="' . $url . '"', $html);
        self::assertStringContainsString('>Create your account</a>', $html);
        self::assertSame(2, substr_count($html, $url), 'once in the button, once as the fallback text');
    }

    public function testItEscapesMarkupInTheTextAndTheSubject(): void
    {
        // Arrange
        $body = 'Hello <script>alert(1)</script>';

        // Act
        $html = MailTemplate::render('A & B <b>', $body, null, null, 'cid:logo');

        // Assert
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringContainsString('A &amp; B &lt;b&gt;', $html);
    }
}
