<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Emergency\EmergencyConfig;

use OwnPass\Emergency\EmergencyConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmergencyConfig::class)]
#[CoversMethod(EmergencyConfig::class, 'enabledFromEnvironment')]
final class EnabledFromEnvironmentTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('EMERGENCY_ACCESS');
    }

    /** @return iterable<string, array{string, bool}> */
    public static function values(): iterable
    {
        yield 'empty' => ['', true];
        yield 'on' => ['on', true];
        yield 'off' => ['off', false];
        yield 'false' => ['false', false];
        yield 'zero' => ['0', false];
    }

    #[DataProvider('values')]
    public function testReadsTheSwitch(string $value, bool $enabled): void
    {
        putenv('EMERGENCY_ACCESS=' . $value);

        $result = EmergencyConfig::enabledFromEnvironment();

        self::assertSame($enabled, $result);
    }

    public function testIsOnWhenNotSet(): void
    {
        putenv('EMERGENCY_ACCESS');

        $result = EmergencyConfig::enabledFromEnvironment();

        self::assertTrue($result);
    }
}
