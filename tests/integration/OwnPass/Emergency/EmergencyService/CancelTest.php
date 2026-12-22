<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Emergency\EmergencyService;

use OwnPass\Emergency\EmergencyService;
use OwnPass\Tests\Integration\EmergencyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(EmergencyService::class)]
#[CoversMethod(EmergencyService::class, 'cancel')]
final class CancelTest extends EmergencyTestCase
{
    public function testWithdrawsTheRequest(): void
    {
        $this->grant();
        $this->emergency->request($this->bob, self::GRANT);

        $grant = $this->emergency->cancel($this->bob, self::GRANT);

        self::assertSame(['ready', null], [$grant['status'], $grant['requestedAt']]);
    }
}
