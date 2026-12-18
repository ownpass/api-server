<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use OwnPass\Http\IfMatch;
use OwnPass\Http\JsonBody;
use OwnPass\Http\PathId;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class UpdateRecordHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly RecordService $records)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $id = PathId::uuid($request, 'recordId');
        $revision = IfMatch::revision($request);
        $body = JsonBody::object($request);
        RecordBody::assertSizes($body);
        $fields = new Fields($body, ['key', 'data']);
        $key = $fields->encString('key', required: false);
        $data = $fields->encString('data');
        $fields->done();
        \assert($data !== null);

        $record = $this->records->update($auth, $id, $revision, $key, $data);

        return new JsonResponse($record, 200, ['ETag' => '"' . $record['revision'] . '"', 'Cache-Control' => 'no-store']);
    }
}
