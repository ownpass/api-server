<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Emergency\EmergencyService;

use OwnPass\Emergency\EmergencyService;
use OwnPass\Tests\Integration\EmergencyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(EmergencyService::class)]
#[CoversMethod(EmergencyService::class, 'delete')]
final class DeleteTest extends EmergencyTestCase
{
    public function testLetsTheContactStepBack(): void
    {
        $this->grant();

        $this->emergency->delete($this->bob, self::GRANT);

        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM emergency_grants'));
    }

    public function testHidesTheGrantFromOthers(): void
    {
        $this->grant();
        $stranger = $this->asAccount('0193a7c0-0000-7000-8000-0000000000ff');

        $problem = $this->problemOf(fn () => $this->emergency->delete($stranger, self::GRANT));

        self::assertSame(404, $problem->status);
    }
}
