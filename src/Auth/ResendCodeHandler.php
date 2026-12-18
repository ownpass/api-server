<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\EmptyResponse;
use OwnPass\Http\ProblemException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ResendCodeHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly DeviceService $devices)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access', 'pending']);
        $deviceId = (string) $request->getAttribute('deviceId');
        if (preg_match('/^[0-9a-f-]{36}$/', $deviceId) !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        $this->devices->resendCode($auth, $deviceId);

        return new EmptyResponse(204);
    }
}
