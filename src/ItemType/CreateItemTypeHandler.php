<?php

declare(strict_types=1);

namespace OwnPass\ItemType;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Admin\AdminGuard;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CreateItemTypeHandler implements RequestHandlerInterface
{
    public function __construct(private readonly AdminGuard $admin, private readonly ItemTypeService $types)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->admin->authenticate($request);

        return new JsonResponse($this->types->create(ItemTypeValidator::validate(JsonBody::object($request))), 201);
    }
}
