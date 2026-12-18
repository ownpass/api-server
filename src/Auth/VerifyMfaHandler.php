<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class VerifyMfaHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly MfaService $mfa)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['pending']);
        $fields = new Fields(JsonBody::object($request), ['code']);
        $code = $fields->string('code', min: 6, max: 32);
        $fields->done();
        \assert($code !== null);

        $remote = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');

        return new JsonResponse($this->mfa->verifyLogin($auth, $code, $remote), 200, ['Cache-Control' => 'no-store']);
    }
}
