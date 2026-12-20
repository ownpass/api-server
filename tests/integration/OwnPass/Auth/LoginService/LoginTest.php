<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\LoginService;

use OwnPass\Auth\DeviceService;
use OwnPass\Auth\LoginService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\ProblemException;
use OwnPass\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use Laminas\Diactoros\ServerRequest;

#[CoversClass(LoginService::class)]
#[CoversMethod(LoginService::class, 'login')]
final class LoginTest extends DatabaseTestCase
{
    private LoginService $login;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login = new LoginService($this->db, new RateLimiter($this->db));
    }

    public function testAWrongAuthKeyAndAnUnknownEmailGiveTheSameProblem(): void
    {
        // Arrange
        $this->createAccount();

        // Act
        $wrong = $this->problemOf(fn () => $this->login->login('alice@example.com', str_repeat('A', 43), 'control-panel', null, '10.0.0.1'));
        $unknown = $this->problemOf(fn () => $this->login->login('nobody@example.com', str_repeat('A', 43), 'control-panel', null, '10.0.0.1'));

        // Assert
        self::assertSame([401, 'invalid_credentials'], [$wrong->status, $wrong->problemCode]);
        self::assertSame([401, 'invalid_credentials'], [$unknown->status, $unknown->problemCode]);
    }

    public function testANewDeviceGetsDeviceRequiredAndNoKeys(): void
    {
        // Arrange
        $this->createAccount();

        // Act
        $result = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', null, '10.0.0.1');

        // Assert
        self::assertSame('device_required', $result['status']);
        self::assertArrayNotHasKey('keys', $result);
        self::assertArrayNotHasKey('session', $result);
    }

    public function testAnActiveDeviceGetsASessionWithKeys(): void
    {
        // Arrange
        $this->createAccount();
        $deviceToken = $this->activatedDevice();

        // Act
        $result = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $deviceToken, '10.0.0.1');

        // Assert
        self::assertSame('authenticated', $result['status']);
        self::assertSame('alice@example.com', $result['account']['email']);
        self::assertSame(65536, $result['keys']['kdf']['memoryKiB']);
        self::assertNotEmpty($result['session']['accessToken']);
    }

    public function testAnAccountWithASecondFactorGetsMfaRequiredAfterTheDevice(): void
    {
        // Arrange
        $this->createAccount();
        $deviceToken = $this->activatedDevice();
        $this->db->executeStatement('UPDATE accounts SET mfa_enabled = true');

        // Act
        $result = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', $deviceToken, '10.0.0.1');

        // Assert
        self::assertSame('mfa_required', $result['status']);
        self::assertArrayNotHasKey('keys', $result);
    }

    public function testADisabledClientIsRefused(): void
    {
        // Arrange
        $this->createAccount();
        $this->db->executeStatement("UPDATE clients SET enabled = false WHERE id = 'android-app'");

        // Act
        $problem = $this->problemOf(fn () => $this->login->login('alice@example.com', self::AUTH_KEY, 'android-app', null, '10.0.0.1'));

        // Assert
        self::assertSame([403, 'client_disabled'], [$problem->status, $problem->problemCode]);
    }

    public function testAnInactiveAccountIsRefusedAfterTheProof(): void
    {
        // Arrange
        $this->createAccount();
        $this->db->executeStatement("UPDATE accounts SET status = 'inactive'");

        // Act
        $problem = $this->problemOf(fn () => $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', null, '10.0.0.1'));

        // Assert
        self::assertSame([403, 'account_inactive'], [$problem->status, $problem->problemCode]);
    }

    public function testTheEleventhAttemptForOneEmailIsRateLimited(): void
    {
        // Arrange
        $this->createAccount();
        for ($i = 0; $i < 10; $i++) {
            $this->problemOf(fn () => $this->login->login('alice@example.com', str_repeat('A', 43), 'control-panel', null, '10.0.0.' . $i));
        }

        // Act
        $problem = $this->problemOf(fn () => $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', null, '10.0.0.99'));

        // Assert
        self::assertSame(429, $problem->status);
        self::assertArrayHasKey('Retry-After', $problem->headers);
    }

    /** Runs the device flow of the spec and returns the device token of an activated device. */
    private function activatedDevice(): string
    {
        $limiter = new RateLimiter($this->db);
        $devices = new DeviceService($this->db, $this->recordingMailer(), $this->login, $limiter);
        $pending = $this->login->login('alice@example.com', self::AUTH_KEY, 'control-panel', null, '10.0.0.1');
        $registered = $devices->register($this->authenticate($pending['pendingToken'], 'pending'), 'Laptop', null, '10.0.0.1', 'test');
        $devices->activate($this->authenticate($pending['pendingToken'], 'pending'), $registered['device']['id'], $this->lastCode());

        return $registered['deviceToken'];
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
