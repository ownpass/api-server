<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Account\RegisterHandler;

use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Stream;
use OwnPass\Account\AccountRegistrar;
use OwnPass\Account\RegisterData;
use OwnPass\Account\RegisterHandler;
use OwnPass\Account\RegisterRequestValidator;
use OwnPass\Auth\RateLimiter;
use OwnPass\Http\ProblemException;
use OwnPass\Tests\Unit\OwnPass\Account\RegisterRequestValidator\ValidateTest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(RegisterHandler::class)]
#[CoversMethod(RegisterHandler::class, 'handle')]
final class HandleTest extends TestCase
{
    public function testReturns201WithTheAccountAndNoStore(): void
    {
        // Arrange
        $registrar = $this->createMock(AccountRegistrar::class);
        $registrar->expects(self::once())->method('register')->with(self::isInstanceOf(RegisterData::class))
            ->willReturn(['id' => '0193a7c0-0000-7000-8000-000000000001']);
        $handler = new RegisterHandler(new RegisterRequestValidator(), $registrar, $this->createStub(RateLimiter::class));

        // Act
        $response = $handler->handle($this->request(json_encode(ValidateTest::validBody(), JSON_THROW_ON_ERROR)));

        // Assert
        self::assertSame(201, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('{"id":"0193a7c0-0000-7000-8000-000000000001"}', (string) $response->getBody());
    }

    public function testAnInvalidBodyNeverReachesTheRegistrar(): void
    {
        // Arrange
        $registrar = $this->createMock(AccountRegistrar::class);
        $registrar->expects(self::never())->method('register');
        $handler = new RegisterHandler(new RegisterRequestValidator(), $registrar, $this->createStub(RateLimiter::class));

        // Act
        $this->expectException(ProblemException::class);
        $handler->handle($this->request('[1,2]'));

        // Assert: the exception above is the assertion.
    }

    public function testCountsTheRequestAgainstTheAddressLimit(): void
    {
        // Arrange
        $limiter = $this->createMock(RateLimiter::class);
        $limiter->expects(self::once())->method('hit')->with('register:ip:203.0.113.9', 10, 3600);
        $registrar = $this->createStub(AccountRegistrar::class);
        $registrar->method('register')->willReturn(['id' => 'x']);
        $handler = new RegisterHandler(new RegisterRequestValidator(), $registrar, $limiter);

        // Act
        $handler->handle($this->request(json_encode(ValidateTest::validBody(), JSON_THROW_ON_ERROR), '203.0.113.9'));

        // Assert: the mock expectation above.
    }

    public function testARateLimitedRequestNeverReachesTheRegistrar(): void
    {
        // Arrange
        $limiter = $this->createStub(RateLimiter::class);
        $limiter->method('hit')->willThrowException(new ProblemException(429, 'rate_limited', 'Too many requests'));
        $registrar = $this->createMock(AccountRegistrar::class);
        $registrar->expects(self::never())->method('register');
        $handler = new RegisterHandler(new RegisterRequestValidator(), $registrar, $limiter);

        // Act
        $this->expectException(ProblemException::class);
        $handler->handle($this->request(json_encode(ValidateTest::validBody(), JSON_THROW_ON_ERROR)));

        // Assert: the exception above is the assertion.
    }

    private function request(string $body, string $remote = '127.0.0.1'): ServerRequest
    {
        $stream = new Stream('php://memory', 'wb+');
        $stream->write($body);
        $stream->rewind();

        return (new ServerRequest(['REMOTE_ADDR' => $remote], [], '/v1/auth/register', 'POST'))->withBody($stream);
    }
}
