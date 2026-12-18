<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\EmptyResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class DisableTotpHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly MfaService $mfa)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $fields = new Fields(JsonBody::object($request), ['currentAuthKey']);
        $key = $fields->string('currentAuthKey', '/^[A-Za-z0-9_-]{43}$/', 43, 43);
        $fields->done();
        \assert($key !== null);
        $this->mfa->disable($auth, $key);

        return new EmptyResponse(204);
    }
}
