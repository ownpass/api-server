<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Icons\CurlWebClient;

use OwnPass\Icons\CurlWebClient;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CurlWebClient::class)]
#[CoversMethod(CurlWebClient::class, 'isPublic')]
final class IsPublicTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function addresses(): iterable
    {
        yield 'public' => ['93.184.215.14', true];
        yield 'loopback' => ['127.0.0.1', false];
        yield 'private 10' => ['10.0.0.5', false];
        yield 'private 172' => ['172.18.0.2', false];
        yield 'private 192' => ['192.168.1.1', false];
        yield 'link local, cloud metadata' => ['169.254.169.254', false];
        yield 'carrier grade NAT' => ['100.64.0.1', false];
        yield 'this network' => ['0.0.0.0', false];
        yield 'multicast' => ['224.0.0.1', false];
        yield 'IPv6' => ['2606:2800:21f:cb07:6820:80da:af6b:8b2c', false];
    }

    #[DataProvider('addresses')]
    public function testAllowsOnlyPublicAddresses(string $address, bool $public): void
    {
        $result = CurlWebClient::isPublic($address);

        self::assertSame($public, $result);
    }
}
