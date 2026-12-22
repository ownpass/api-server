<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Icons\IconConfig;

use OwnPass\Icons\IconConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(IconConfig::class)]
#[CoversMethod(IconConfig::class, 'enabledFromEnvironment')]
final class EnabledFromEnvironmentTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('ICONS');
    }

    /** @return iterable<string, array{string, bool}> */
    public static function values(): iterable
    {
        yield 'empty' => ['', true];
        yield 'on' => ['on', true];
        yield 'off' => ['off', false];
    }

    #[DataProvider('values')]
    public function testReadsTheSwitch(string $value, bool $enabled): void
    {
        putenv('ICONS=' . $value);

        $result = IconConfig::enabledFromEnvironment();

        self::assertSame($enabled, $result);
    }
}
