<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\EmptyResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class LogoutHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly SessionService $sessions)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->sessions->revokeSession($this->auth->authenticate($request, ['access'])->sessionId);

        return new EmptyResponse(204);
    }
}
