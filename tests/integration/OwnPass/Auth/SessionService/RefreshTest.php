<?php

declare(strict_types=1);

namespace OwnPass\Tests\Integration\OwnPass\Auth\SessionService;

use Laminas\Diactoros\ServerRequest;
use OwnPass\Auth\DeviceService;
use OwnPass\Auth\LoginService;
use OwnPass\Auth\RateLimiter;
use OwnPass\Auth\SessionService;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\ProblemException;
use OwnPass\Tests\Integration\DatabaseTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;

#[CoversClass(SessionService::class)]
#[CoversMethod(SessionService::class, 'refresh')]
final class RefreshTest extends DatabaseTestCase
{
    private SessionService $sessions;
    /** @var array<string, string> */
    private array $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createAccount();
        $limiter = new RateLimiter($this->pdo);
        $login = new LoginService($this->pdo, $limiter);
        $this->sessions = new SessionService($this->pdo, $login);
        $devices = new DeviceService($this->pdo, $this->recordingMailer(), $login, $limiter);
        $pending = $login->login('alice@example.com', self::AUTH_KEY, 'control-panel', null, '10.0.0.1');
        $registered = $devices->register($this->authenticate($pending['pendingToken'], 'pending'), 'Laptop', null, '10.0.0.1', 'test');
        $result = $devices->activate($this->authenticate($pending['pendingToken'], 'pending'), $registered['device']['id'], $this->lastCode());
        \assert(is_array($result));
        $this->session = $result['session'];
    }

    public function testRotatesTheRefreshTokenAndInvalidatesTheOldAccessToken(): void
    {
        // Arrange
        $old = $this->session;

        // Act
        $new = $this->sessions->refresh($old['refreshToken']);

        // Assert
        self::assertNotSame($old['refreshToken'], $new['refreshToken']);
        self::assertNotSame($old['accessToken'], $new['accessToken']);
        $this->expectException(ProblemException::class);
        (new TokenAuthenticator($this->pdo))->authenticate(
            (new ServerRequest())->withHeader('Authorization', 'Bearer ' . $old['accessToken']),
            ['access'],
        );
    }

    public function testReusingARotatedTokenRevokesTheWholeSession(): void
    {
        // Arrange
        $new = $this->sessions->refresh($this->session['refreshToken']);

        // Act
        $problem = $this->problemOf(fn () => $this->sessions->refresh($this->session['refreshToken']));

        // Assert
        self::assertSame(401, $problem->status);
        $stillWorks = $this->problemOf(fn () => $this->sessions->refresh($new['refreshToken']));
        self::assertSame(401, $stillWorks->status);
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        // Arrange
        $token = str_repeat('x', 43);

        // Act
        $problem = $this->problemOf(fn () => $this->sessions->refresh($token));

        // Assert
        self::assertSame('invalid_credentials', $problem->problemCode);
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
