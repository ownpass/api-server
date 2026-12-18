<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Auth\Totp;

use OwnPass\Auth\Totp;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Totp::class)]
#[CoversMethod(Totp::class, 'code')]
final class CodeTest extends TestCase
{
    /** RFC 6238 appendix B, SHA1 secret "12345678901234567890", last six of the eight digit values. */
    #[DataProvider('rfcVectors')]
    public function testMatchesTheRfc6238Vectors(int $time, string $expected): void
    {
        // Arrange
        $secret = Totp::base32Encode('12345678901234567890');

        // Act
        $code = Totp::code($secret, intdiv($time, 30));

        // Assert
        self::assertSame($expected, $code);
    }

    /** @return iterable<string, array{int, string}> */
    public static function rfcVectors(): iterable
    {
        yield 'T=59' => [59, '287082'];
        yield 'T=1111111109' => [1111111109, '081804'];
        yield 'T=1111111111' => [1111111111, '050471'];
        yield 'T=1234567890' => [1234567890, '005924'];
        yield 'T=2000000000' => [2000000000, '279037'];
    }
}
