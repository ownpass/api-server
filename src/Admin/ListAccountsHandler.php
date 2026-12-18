<?php

declare(strict_types=1);

namespace OwnPass\Admin;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Paging;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ListAccountsHandler implements RequestHandlerInterface
{
    public function __construct(private readonly AdminGuard $admin, private readonly AdminService $service)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->admin->authenticate($request);
        $page = Paging::read($request);

        return new JsonResponse($this->service->listAccounts($page['limit'], $page['cursor']), 200, ['Cache-Control' => 'no-store']);
    }
}
