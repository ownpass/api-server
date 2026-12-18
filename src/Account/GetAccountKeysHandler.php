<?php

declare(strict_types=1);

namespace OwnPass\Account;

use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class GetAccountKeysHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly AccountService $accounts)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);

        return new JsonResponse($this->accounts->keys($auth), 200, ['Cache-Control' => 'no-store']);
    }
}
