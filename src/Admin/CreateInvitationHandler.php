<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CreateInvitationHandler implements RequestHandlerInterface
{
    public function __construct(private readonly AdminGuard $admin, private readonly AdminService $service)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->admin->authenticate($request);
        $fields = new Fields(JsonBody::object($request), ['name', 'email', 'role']);
        $name = $fields->string('name', min: 1, max: 100);
        $email = $fields->email();
        $role = $fields->string('role', '/^(user|admin)$/', 4, 5);
        $fields->done();
        \assert($name !== null && $email !== null && $role !== null);

        return new JsonResponse($this->service->invite($auth->accountId, $name, $email, $role), 201, ['Cache-Control' => 'no-store']);
    }
}
