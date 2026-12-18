<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Laminas\Diactoros\Response\EmptyResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\PathId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class LeaveShareHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly ShareService $shares)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $this->shares->leave($auth, PathId::uuid($request, 'recordId'), PathId::uuid($request, 'accountId'));

        return new EmptyResponse(204);
    }
}
