<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Icons\IconFetcher;

use OwnPass\Icons\IconFetcher;
use OwnPass\Icons\Response;
use OwnPass\Icons\WebClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(IconFetcher::class)]
#[CoversMethod(IconFetcher::class, 'fetch')]
final class FetchTest extends TestCase
{
    private const PNG = "\x89PNG\r\n\x1a\nimage";

    public function testTakesFaviconIcoWhenThePageNamesNoIcon(): void
    {
        $web = $this->web(['example.com/favicon.ico' => new Response(200, self::PNG)]);

        $icon = (new IconFetcher($web))->fetch('example.com');

        self::assertSame('image/png', $icon?->type);
    }

    public function testPrefersTheSmallestSharpIconThePageNames(): void
    {
        // Arrange
        $page = '<link rel="icon" sizes="16x16" href="/16.png"><link rel="icon" sizes="192x192" href="/192.png">'
            . '<link href=\'img/64.png\' sizes=64x64 rel=\'shortcut icon\'>';
        $web = $this->web([
            'example.com/' => new Response(200, $page),
            'example.com/img/64.png' => new Response(200, self::PNG . '64'),
            'example.com/192.png' => new Response(200, self::PNG . '192'),
        ]);

        // Act
        $icon = (new IconFetcher($web))->fetch('example.com');

        // Assert
        self::assertSame(self::PNG . '64', $icon?->bytes);
    }

    public function testFollowsARedirectToAnotherPublicHost(): void
    {
        $web = $this->web([
            'example.com/favicon.ico' => new Response(301, '', 'https://cdn.example.net/i.png'),
            'cdn.example.net/i.png' => new Response(200, self::PNG),
        ]);

        $icon = (new IconFetcher($web))->fetch('example.com');

        self::assertSame(self::PNG, $icon?->bytes);
    }

    public function testNeverAsksAnAddressThatARedirectNames(): void
    {
        // Arrange
        $web = $this->createStub(WebClient::class);
        $asked = [];
        $web->method('get')->willReturnCallback(static function (string $host) use (&$asked): Response {
            $asked[] = $host;

            return new Response(302, '', 'https://169.254.169.254/latest');
        });

        // Act
        (new IconFetcher($web))->fetch('example.com');

        // Assert
        self::assertSame(['example.com', 'example.com'], $asked);
    }

    public function testRefusesSomethingThatIsNotAnImage(): void
    {
        $web = $this->web(['example.com/favicon.ico' => new Response(200, '<svg onload="alert(1)"/>')]);

        $icon = (new IconFetcher($web))->fetch('example.com');

        self::assertNull($icon);
    }

    public function testRefusesAnImageThatIsTooLarge(): void
    {
        $web = $this->web(['example.com/favicon.ico' => new Response(200, self::PNG . str_repeat('x', 102400))]);

        $icon = (new IconFetcher($web))->fetch('example.com');

        self::assertNull($icon);
    }

    /** @param array<string, Response> $answers by host and path */
    private function web(array $answers): WebClient
    {
        $web = $this->createStub(WebClient::class);
        $web->method('get')->willReturnCallback(static fn (string $host, string $path): ?Response => $answers[$host . $path] ?? null);

        return $web;
    }
}
