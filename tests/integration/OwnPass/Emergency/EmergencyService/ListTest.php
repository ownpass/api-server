<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Emergency\EmergencyService;

use OwnPass\Emergency\EmergencyService;
use OwnPass\Tests\Integration\EmergencyTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(EmergencyService::class)]
#[CoversMethod(EmergencyService::class, 'list')]
final class ListTest extends EmergencyTestCase
{
    public function testShowsAGrantToBothSides(): void
    {
        $this->grant();

        $owner = $this->emergency->list($this->access);
        $contact = $this->emergency->list($this->bob);

        self::assertSame([self::GRANT], array_column($owner['granted'], 'id'));
        self::assertSame([self::GRANT], array_column($contact['received'], 'id'));
        self::assertSame([[], []], [$owner['received'], $contact['granted']]);
    }

    public function testGivesTheWrappedKeyToTheOwnerOnly(): void
    {
        $this->grant();

        $owner = $this->emergency->list($this->access);
        $contact = $this->emergency->list($this->bob);

        self::assertSame([self::enc('G'), false], [$owner['granted'][0]['key'], isset($contact['received'][0]['key'])]);
    }
}
