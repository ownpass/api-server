<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use Laminas\Diactoros\Response\EmptyResponse;
use OwnPass\Http\PathId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Deactivates or activates an account, depending on how it was built. */
final class SetAccountStatusHandler implements RequestHandlerInterface
{
    private function __construct(private readonly AdminGuard $admin, private readonly AdminService $service, private readonly bool $active)
    {
    }

    public static function deactivate(AdminGuard $admin, AdminService $service): self
    {
        return new self($admin, $service, false);
    }

    public static function activate(AdminGuard $admin, AdminService $service): self
    {
        return new self($admin, $service, true);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->admin->authenticate($request);
        $id = PathId::uuid($request, 'accountId');
        $this->active ? $this->service->activate($id) : $this->service->deactivate($id);

        return new EmptyResponse(204);
    }
}
