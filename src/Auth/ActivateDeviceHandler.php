<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use OwnPass\Http\ProblemException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ActivateDeviceHandler implements RequestHandlerInterface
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

        $fields = new Fields(JsonBody::object($request), ['code']);
        $code = $fields->string('code', min: 4, max: 32);
        $fields->done();
        \assert($code !== null);

        $result = $this->devices->activate($auth, $deviceId, $code);

        return $result === null ? new EmptyResponse(204) : new JsonResponse($result, 200, ['Cache-Control' => 'no-store']);
    }
}
