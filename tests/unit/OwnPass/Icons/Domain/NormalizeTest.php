<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Icons\Domain;

use OwnPass\Icons\Domain;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Domain::class)]
#[CoversMethod(Domain::class, 'normalize')]
final class NormalizeTest extends TestCase
{
    public function testGivesThePublicNameInLowerCase(): void
    {
        $result = Domain::normalize('Accounts.Example.COM');

        self::assertSame('accounts.example.com', $result);
    }

    /** @return iterable<string, array{string}> */
    public static function refused(): iterable
    {
        yield 'IPv4 address' => ['127.0.0.1'];
        yield 'IPv6 address' => ['::1'];
        yield 'single label' => ['localhost'];
        yield 'private suffix' => ['router.lan'];
        yield 'port' => ['example.com:8080'];
        yield 'path' => ['example.com/admin'];
        yield 'credentials' => ['user@example.com'];
        yield 'trailing newline' => ["example.com\n"];
    }

    #[DataProvider('refused')]
    public function testRefusesAnythingElse(string $domain): void
    {
        $result = Domain::normalize($domain);

        self::assertNull($result);
    }
}
