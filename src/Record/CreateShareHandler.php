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

final class CreateShareHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly ShareService $shares)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $recordId = PathId::uuid($request, 'recordId');
        $body = JsonBody::object($request);
        RecordBody::assertSizes($body);
        $fields = new Fields([], []);
        $share = ShareBody::read($body, '', $fields);
        $fields->done();
        \assert($share !== null);

        return new JsonResponse(
            $this->shares->create($auth, $recordId, $share['recipientId'], $share['access'], $share['key']),
            201,
            ['Cache-Control' => 'no-store'],
        );
    }
}
