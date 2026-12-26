<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class BeginTotpHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly MfaService $mfa)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);

        $fields = new Fields(JsonBody::object($request), ['currentAuthKey']);
        $key = $fields->key32('currentAuthKey');
        $fields->done();
        \assert($key !== null);

        return new JsonResponse($this->mfa->begin($auth, $key), 200, ['Cache-Control' => 'no-store']);
    }
}
