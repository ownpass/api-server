<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\DeviceService;

use OwnPass\Auth\AuthContext;
use OwnPass\Auth\DeviceService;
use OwnPass\Auth\LoginService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Http\ProblemException;
use OwnPass\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(DeviceService::class)]
#[CoversMethod(DeviceService::class, 'activate')]
final class ActivateTest extends DatabaseTestCase
{
    private DeviceService $devices;
    private AuthContext $auth;
    private string $pendingToken;
    private string $deviceId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createAccount();
        $limiter = new RateLimiter($this->pdo);
        $login = new LoginService($this->pdo, $limiter);
        $this->devices = new DeviceService($this->pdo, $this->recordingMailer(), $login, $limiter);
        $pending = $login->login('alice@example.com', self::AUTH_KEY, 'control-panel', null, '10.0.0.1');
        $this->pendingToken = $pending['pendingToken'];
        $registered = $this->devices->register($this->authenticate($this->pendingToken, 'pending'), 'Laptop', null, '10.0.0.1', 'test');
        $this->deviceId = $registered['device']['id'];
        $this->auth = $this->authenticate($this->pendingToken, 'pending');
    }

    public function testTheEmailedCodeFinishesTheLoginWithASession(): void
    {
        // Arrange
        $code = $this->lastCode();

        // Act
        $result = $this->devices->activate($this->auth, $this->deviceId, $code);

        // Assert
        self::assertIsArray($result);
        self::assertSame('authenticated', $result['status']);
    }

    public function testAWrongCodeIsRefusedAndTheCodeDiesAfterFiveTries(): void
    {
        // Arrange
        $code = $this->lastCode();
        $wrong = $code === '00000000' ? '11111111' : '00000000';
        for ($i = 0; $i < 5; $i++) {
            $this->problemOf(fn () => $this->devices->activate($this->auth, $this->deviceId, $wrong));
        }

        // Act
        $problem = $this->problemOf(fn () => $this->devices->activate($this->auth, $this->deviceId, $code));

        // Assert
        self::assertSame(401, $problem->status);
    }

    public function testAPendingTokenCannotActivateAnotherDevice(): void
    {
        // Arrange
        $other = '0193a7c0-0000-4000-8000-00000000dead';

        // Act
        $problem = $this->problemOf(fn () => $this->devices->activate($this->auth, $other, '12345678'));

        // Assert
        self::assertSame(404, $problem->status);
    }

    public function testTheCodeIsSingleUse(): void
    {
        // Arrange
        $code = $this->lastCode();
        $this->devices->activate($this->auth, $this->deviceId, $code);
        $access = $this->devices;

        // Act
        $problem = $this->problemOf(fn () => $access->activate($this->auth, $this->deviceId, $code));

        // Assert
        self::assertSame(401, $problem->status);
    }

    private function problemOf(callable $call): ProblemException
    {
        try {
            $call();
        } catch (ProblemException $e) {
            return $e;
        }
        self::fail('A ProblemException was expected');
    }
}
