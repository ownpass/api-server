<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Http\TrustedProxies;

use OwnPass\Http\TrustedProxies;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(TrustedProxies::class)]
#[CoversMethod(TrustedProxies::class, 'clientAddress')]
final class ClientAddressTest extends TestCase
{
    public function testWithoutTrustedProxiesTheForwardedHeaderIsIgnored(): void
    {
        // Arrange
        $proxies = TrustedProxies::fromList('');

        // Act
        $address = $proxies->clientAddress(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4']);

        // Assert
        self::assertSame('203.0.113.9', $address);
    }

    public function testAHeaderFromAPeerThatIsNotTrustedIsIgnored(): void
    {
        // Arrange
        $proxies = TrustedProxies::fromList('10.0.0.0/8');

        // Act
        $address = $proxies->clientAddress(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4']);

        // Assert
        self::assertSame('203.0.113.9', $address);
    }

    public function testATrustedProxyHandsOverTheClient(): void
    {
        // Arrange
        $proxies = TrustedProxies::fromList('10.0.0.0/8');

        // Act
        $address = $proxies->clientAddress(['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7']);

        // Assert
        self::assertSame('198.51.100.7', $address);
    }

    public function testAnAddressTheClientPutInFrontCannotBeUsedToHide(): void
    {
        // Arrange
        $proxies = TrustedProxies::fromList('10.0.0.0/8');

        // Act
        $address = $proxies->clientAddress(['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.7']);

        // Assert
        self::assertSame('198.51.100.7', $address);
    }

    public function testAChainOfTrustedProxiesIsWalkedFromTheRight(): void
    {
        // Arrange
        $proxies = TrustedProxies::fromList('10.0.0.0/8, 192.168.0.1');

        // Act
        $address = $proxies->clientAddress(['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7, 192.168.0.1, 10.9.9.9']);

        // Assert
        self::assertSame('198.51.100.7', $address);
    }

    public function testAGarbageEntryStopsTheWalkAtTheLastGoodAddress(): void
    {
        // Arrange
        $proxies = TrustedProxies::fromList('10.0.0.0/8');

        // Act
        $address = $proxies->clientAddress(['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => 'unknown, 10.4.4.4']);

        // Assert
        self::assertSame('10.4.4.4', $address);
    }

    public function testWorksForIpv6Ranges(): void
    {
        // Arrange
        $proxies = TrustedProxies::fromList('fd00::/8');

        // Act
        $address = $proxies->clientAddress(['REMOTE_ADDR' => 'fd12::1', 'HTTP_X_FORWARDED_FOR' => '2001:db8::5']);

        // Assert
        self::assertSame('2001:db8::5', $address);
    }

    public function testARangeThatIsNotAnAddressIsRefused(): void
    {
        // Arrange

        // Act
        $this->expectException(\InvalidArgumentException::class);
        TrustedProxies::fromList('10.0.0.0/33');

        // Assert
    }
}
