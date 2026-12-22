<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Icons\IconService;

use OwnPass\Auth\RateLimiter;
use OwnPass\Icons\IconFetcher;
use OwnPass\Icons\IconService;
use OwnPass\Icons\Response;
use OwnPass\Icons\WebClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(IconService::class)]
#[CoversMethod(IconService::class, 'find')]
final class FindTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/ownpass-icons-test-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory . '/*') ?: []);
        @rmdir($this->directory);
    }

    public function testAsksTheSiteOnceForTheSameDomain(): void
    {
        // Arrange
        $web = $this->createMock(WebClient::class);
        $web->expects(self::exactly(2))->method('get')->willReturn(new Response(200, "\x89PNG\r\n\x1a\nimage"));
        $service = new IconService(new IconFetcher($web), $this->createStub(RateLimiter::class), $this->directory);
        $service->find('example.com', 'first');

        // Act
        $icon = $service->find('example.com', 'second');

        // Assert
        self::assertSame('image/png', $icon?->type);
    }

    public function testRemembersThatADomainHasNoIcon(): void
    {
        // Arrange
        $web = $this->createMock(WebClient::class);
        $web->expects(self::exactly(2))->method('get')->willReturn(null);
        $service = new IconService(new IconFetcher($web), $this->createStub(RateLimiter::class), $this->directory);
        $service->find('example.com', 'first');

        // Act
        $icon = $service->find('example.com', 'first');

        // Assert
        self::assertNull($icon);
    }
}
