<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\DeviceService;

use OwnPass\Auth\DeviceService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(DeviceService::class)]
#[CoversMethod(DeviceService::class, 'list')]
final class ListTest extends SessionTestCase
{
    public function testListsTheOwnDevicesAndMarksTheCurrentOne(): void
    {
        // Arrange
        $devices = new DeviceService($this->pdo, $this->recordingMailer(), $this->login, new RateLimiter($this->pdo));

        // Act
        $list = $devices->list($this->access);

        // Assert
        self::assertCount(1, $list);
        self::assertSame('Laptop', $list[0]['name']);
        self::assertTrue($list[0]['active']);
        self::assertTrue($list[0]['current']);
    }

    public function testDoesNotListTheDevicesOfAnotherAccount(): void
    {
        // Arrange
        $foreign = $this->foreignDevice();
        $devices = new DeviceService($this->pdo, $this->recordingMailer(), $this->login, new RateLimiter($this->pdo));

        // Act
        $list = $devices->list($this->access);

        // Assert
        self::assertSame(['Laptop'], array_column($list, 'name'));
    }
}
