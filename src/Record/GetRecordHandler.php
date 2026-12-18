<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\PathId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class GetRecordHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly RecordService $records)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $record = $this->records->get($auth, PathId::uuid($request, 'recordId'));

        return new JsonResponse($record, 200, ['ETag' => '"' . $record['revision'] . '"', 'Cache-Control' => 'no-store']);
    }
}
