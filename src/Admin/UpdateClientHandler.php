<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\JsonBody;
use OwnPass\Http\ProblemException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class UpdateClientHandler implements RequestHandlerInterface
{
    public function __construct(private readonly AdminGuard $admin, private readonly AdminService $service)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->admin->authenticate($request);
        $id = (string) $request->getAttribute('clientId');
        if (preg_match('/^[a-z0-9][a-z0-9-]{1,31}$/', $id) !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }
        $body = JsonBody::object($request);
        if (array_keys($body) !== ['enabled'] || !is_bool($body['enabled'])) {
            throw new ProblemException(400, 'validation_failed', 'The request is not valid', [['field' => 'enabled', 'message' => 'Required, and must be true or false']]);
        }

        return new JsonResponse($this->service->setClientEnabled($id, $body['enabled']), 200, ['Cache-Control' => 'no-store']);
    }
}
