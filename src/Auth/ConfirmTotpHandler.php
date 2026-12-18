<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ConfirmTotpHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly MfaService $mfa)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $fields = new Fields(JsonBody::object($request), ['code']);
        $code = $fields->string('code', '/^[0-9]{6}$/', 6, 6);
        $fields->done();
        \assert($code !== null);

        return new JsonResponse($this->mfa->confirm($auth, $code), 200, ['Cache-Control' => 'no-store']);
    }
}
