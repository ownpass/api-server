<?php

declare(strict_types=1);

namespace OwnPass\Record;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class CreateRecordHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly RecordService $records)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $body = JsonBody::object($request);
        RecordBody::assertSizes($body);
        $fields = new Fields($body, ['id', 'key', 'data']);
        $id = $fields->uuid('id');
        $key = $fields->encString('key');
        $data = $fields->encString('data');
        $fields->done();
        \assert($id !== null && $key !== null && $data !== null);

        $record = $this->records->create($auth, $id, $key, $data);

        return new JsonResponse($record, 201, ['ETag' => '"' . $record['revision'] . '"', 'Cache-Control' => 'no-store']);
    }
}
