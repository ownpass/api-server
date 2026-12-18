<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RegisterDeviceHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly DeviceService $devices)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access', 'pending']);
        $fields = new Fields(JsonBody::object($request), ['name', 'description']);
        $name = $fields->string('name', max: 100);
        $description = $fields->string('description', max: 255, required: false);
        $fields->done();
        \assert($name !== null);

        $params = $request->getServerParams();
        $result = $this->devices->register(
            $auth,
            $name,
            $description,
            (string) ($params['REMOTE_ADDR'] ?? ''),
            $request->getHeaderLine('User-Agent'),
        );

        return new JsonResponse($result, 201, ['Cache-Control' => 'no-store']);
    }
}
