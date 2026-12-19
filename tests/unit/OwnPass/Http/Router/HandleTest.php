<?php

declare(strict_types=1);

namespace OwnPass\Tests\Unit\OwnPass\Http\Router;

use Laminas\Diactoros\ServerRequest;
use OwnPass\Http\HealthHandler;
use OwnPass\Http\Router;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\TestCase;

#[CoversClass(Router::class)]
#[CoversMethod(Router::class, 'handle')]
final class HandleTest extends TestCase
{
    public function testKnownRouteReachesItsHandler(): void
    {
        // Arrange
        $router = new Router();
        $router->add('GET', '/v1/health', new HealthHandler());

        // Act
        $response = $router->handle(new ServerRequest([], [], '/v1/health', 'GET'));

        // Assert
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"status":"ok"}', (string) $response->getBody());
    }

    public function testUnknownPathIsAProblem404(): void
    {
        // Arrange
        $router = new Router();

        // Act
        $response = $router->handle(new ServerRequest([], [], '/nope', 'GET'));

        // Assert
        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
    }

    public function testWrongMethodIsAProblem405WithAllowHeader(): void
    {
        // Arrange
        $router = new Router();
        $router->add('GET', '/v1/health', new HealthHandler());

        // Act
        $response = $router->handle(new ServerRequest([], [], '/v1/health', 'POST'));

        // Assert
        self::assertSame(405, $response->getStatusCode());
        self::assertSame('GET', $response->getHeaderLine('Allow'));
    }

    public function testBracedSegmentBecomesARequestAttribute(): void
    {
        // Arrange
        $router = new Router();
        $router->add('POST', '/v1/devices/{deviceId}/activate', new class implements \Psr\Http\Server\RequestHandlerInterface {
            public function handle(\Psr\Http\Message\ServerRequestInterface $request): \Psr\Http\Message\ResponseInterface
            {
                return new \Laminas\Diactoros\Response\JsonResponse(['id' => $request->getAttribute('deviceId')]);
            }
        });

        // Act
        $response = $router->handle(new ServerRequest([], [], '/v1/devices/abc-123/activate', 'POST'));

        // Assert
        self::assertSame('{"id":"abc-123"}', (string) $response->getBody());
    }

    public function testAnUnexpectedErrorIsAProblem500ThatOnlyTheLogExplains(): void
    {
        // Arrange
        $router = new Router();
        $router->add('GET', '/v1/broken', new class implements \Psr\Http\Server\RequestHandlerInterface {
            public function handle(\Psr\Http\Message\ServerRequestInterface $request): \Psr\Http\Message\ResponseInterface
            {
                throw new \RuntimeException('secret database detail');
            }
        });
        $log = (string) tempnam(sys_get_temp_dir(), 'log');
        $previous = (string) ini_set('error_log', $log);

        // Act
        $response = $router->handle(new ServerRequest([], [], '/v1/broken', 'GET'));

        // Assert
        ini_set('error_log', $previous);
        $logged = (string) file_get_contents($log);
        unlink($log);
        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('"code":"internal_error"', (string) $response->getBody());
        self::assertStringNotContainsString('secret database detail', (string) $response->getBody());
        self::assertStringContainsString('secret database detail', $logged);
    }
}
