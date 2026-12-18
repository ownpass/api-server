<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Laminas\Diactoros\Response\EmptyResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\IfMatch;
use OwnPass\Http\PathId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class DeleteRecordHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly RecordService $records)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $this->records->delete($auth, PathId::uuid($request, 'recordId'), IfMatch::revision($request));

        return new EmptyResponse(204);
    }
}
