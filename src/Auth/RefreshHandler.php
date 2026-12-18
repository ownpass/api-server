<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RefreshHandler implements RequestHandlerInterface
{
    public function __construct(private readonly SessionService $sessions, private readonly RateLimiter $limiter)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->limiter->hit('refresh:ip:' . (string) ($request->getServerParams()['REMOTE_ADDR'] ?? ''), 120, 900);

        $fields = new Fields(JsonBody::object($request), ['refreshToken']);
        $token = $fields->string('refreshToken', '/^[A-Za-z0-9_-]{32,256}$/', 32, 256);
        $fields->done();
        \assert($token !== null);

        return new JsonResponse($this->sessions->refresh($token), 200, ['Cache-Control' => 'no-store']);
    }
}
