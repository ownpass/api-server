<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ListClientsHandler implements RequestHandlerInterface
{
    public function __construct(private readonly AdminGuard $admin, private readonly AdminService $service)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->admin->authenticate($request);

        return new JsonResponse($this->service->clients(), 200, ['Cache-Control' => 'no-store']);
    }
}
