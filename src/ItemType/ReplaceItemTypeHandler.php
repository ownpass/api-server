<?php

declare(strict_types=1);

namespace OwnPass\ItemType;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Admin\AdminGuard;
use OwnPass\Http\JsonBody;
use OwnPass\Http\ProblemException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ReplaceItemTypeHandler implements RequestHandlerInterface
{
    public function __construct(private readonly AdminGuard $admin, private readonly ItemTypeService $types)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->admin->authenticate($request);
        $id = (string) $request->getAttribute('typeId');
        if (preg_match('/^[a-z][a-z0-9-]{0,31}$/', $id) !== 1) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }

        return new JsonResponse($this->types->replace($id, ItemTypeValidator::validate(JsonBody::object($request))), 200);
    }
}
