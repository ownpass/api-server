<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use Laminas\Diactoros\Response\EmptyResponse;
use OwnPass\Http\PathId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Cancels or resends an invitation, depending on how it was built. */
final class InvitationActionHandler implements RequestHandlerInterface
{
    private function __construct(private readonly AdminGuard $admin, private readonly AdminService $service, private readonly bool $cancel)
    {
    }

    public static function cancel(AdminGuard $admin, AdminService $service): self
    {
        return new self($admin, $service, true);
    }

    public static function resend(AdminGuard $admin, AdminService $service): self
    {
        return new self($admin, $service, false);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->admin->authenticate($request);
        $id = PathId::uuid($request, 'invitationId');
        $this->cancel ? $this->service->cancelInvitation($id) : $this->service->resendInvitation($id);

        return new EmptyResponse(204);
    }
}
