<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\DeviceService;

use OwnPass\Auth\DeviceService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Tests\Integration\SessionTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(DeviceService::class)]
#[CoversMethod(DeviceService::class, 'forget')]
final class ForgetTest extends SessionTestCase
{
    private DeviceService $devices;

    protected function setUp(): void
    {
        parent::setUp();
        $this->devices = new DeviceService($this->pdo, $this->recordingMailer(), $this->login, new RateLimiter($this->pdo));
    }

    public function testAForgottenDeviceNeedsANewActivationToLogIn(): void
    {
        // Arrange
        $id = (string) $this->access->deviceId;

        // Act
        $this->devices->forget($this->access, $id);

        // Assert
        $result = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $this->deviceToken, '10.0.0.1');
        self::assertSame('device_required', $result['status']);
    }

    public function testTheSessionsOfTheDeviceEndAtOnce(): void
    {
        // Arrange
        $id = (string) $this->access->deviceId;

        // Act
        $this->devices->forget($this->access, $id);

        // Assert
        self::assertSame(0, $this->scalar("SELECT count(*) FROM tokens WHERE kind IN ('access', 'refresh')"));
    }

    public function testADeviceOfAnotherAccountIsNotFound(): void
    {
        // Arrange
        $foreign = $this->foreignDevice();

        // Act
        $problem = $this->problemOf(fn () => $this->devices->forget($this->access, $foreign));

        // Assert
        self::assertSame(404, $problem->status);
        self::assertSame(1, $this->scalar("SELECT count(*) FROM devices WHERE id = '{$foreign}'"));
    }
}
