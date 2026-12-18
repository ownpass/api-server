<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use OwnPass\Http\PathId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class UpdateAccountRoleHandler implements RequestHandlerInterface
{
    public function __construct(private readonly AdminGuard $admin, private readonly AdminService $service)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->admin->authenticate($request);
        $id = PathId::uuid($request, 'accountId');
        $fields = new Fields(JsonBody::object($request), ['role']);
        $role = $fields->string('role', '/^(user|admin)$/', 4, 5);
        $fields->done();
        \assert($role !== null);

        return new JsonResponse($this->service->setRole($id, $role), 200, ['Cache-Control' => 'no-store']);
    }
}
