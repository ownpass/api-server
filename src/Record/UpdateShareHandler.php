<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use OwnPass\Http\PathId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class UpdateShareHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly ShareService $shares)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $recordId = PathId::uuid($request, 'recordId');
        $accountId = PathId::uuid($request, 'accountId');
        $fields = new Fields(JsonBody::object($request), ['access']);
        $access = $fields->string('access', '/^(view|edit)$/', 4, 4);
        $fields->done();
        \assert($access !== null);

        return new JsonResponse($this->shares->updateAccess($auth, $recordId, $accountId, $access), 200, ['Cache-Control' => 'no-store']);
    }
}
