<?php

declare(strict_types=1);

namespace OwnPass\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Maps method and path to a handler. A `{name}` segment matches one path segment and becomes a request attribute.
 * Problems thrown by handlers become RFC 9457 responses.
 */
final class Router implements RequestHandlerInterface
{
    /** @var list<array{regex: string, methods: array<string, RequestHandlerInterface>}> */
    private array $routes = [];

    public function add(string $method, string $path, RequestHandlerInterface $handler): void
    {
        $regex = '#^' . preg_replace('#\\\\\{([A-Za-z]+)\\\\\}#', '(?P<$1>[^/]+)', preg_quote($path, '#')) . '$#';
        foreach ($this->routes as $i => $route) {
            if ($route['regex'] === $regex) {
                $this->routes[$i]['methods'][strtoupper($method)] = $handler;

                return;
            }
        }
        $this->routes[] = ['regex' => $regex, 'methods' => [strtoupper($method) => $handler]];
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            foreach ($this->routes as $route) {
                if (preg_match($route['regex'], $request->getUri()->getPath(), $m) !== 1) {
                    continue;
                }

                $handler = $route['methods'][strtoupper($request->getMethod())] ?? null;
                if ($handler === null) {
                    throw new ProblemException(
                        405,
                        'method_not_allowed',
                        'Method not allowed',
                        headers: ['Allow' => implode(', ', array_keys($route['methods']))],
                    );
                }

                foreach ($m as $name => $value) {
                    if (is_string($name)) {
                        $request = $request->withAttribute($name, $value);
                    }
                }

                return $handler->handle($request);
            }

            throw new ProblemException(404, 'not_found', 'Not found');
        } catch (ProblemException $e) {
            return Problem::response($e);
        } catch (\Throwable $e) {
            // The details go to the log, never to the client.
            error_log(sprintf('Uncaught %s: %s in %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));

            return Problem::response(new ProblemException(500, 'internal_error', 'Internal server error'));
        }
    }
}
