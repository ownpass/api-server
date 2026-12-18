<?php

declare(strict_types=1);

namespace OwnPass\ItemType;

use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ListItemTypesHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly ItemTypeService $types)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->auth->authenticate($request, ['access']);
        $types = $this->types->list();
        $etag = ItemTypeService::etag($types);
        if ($request->getHeaderLine('If-None-Match') === $etag) {
            return new EmptyResponse(304, ['ETag' => $etag]);
        }

        return new JsonResponse($types, 200, ['ETag' => $etag, 'Cache-Control' => 'no-cache']);
    }
}
