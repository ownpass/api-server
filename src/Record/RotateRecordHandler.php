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

final class RotateRecordHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly ShareService $shares)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $id = PathId::uuid($request, 'recordId');
        $revision = IfMatch::revision($request);
        $body = JsonBody::object($request);
        RecordBody::assertSizes($body);
        $fields = new Fields($body, ['key', 'data', 'shares']);
        $key = $fields->encString('key');
        $data = $fields->encString('data');

        $shares = [];
        foreach ($fields->list('shares', 1000) ?? [] as $index => $item) {
            if (!is_array($item) || array_is_list($item)) {
                $fields->error("shares[$index]", 'Must be an object');
                continue;
            }
            /** @var array<string, mixed> $item */
            $share = ShareBody::read($item, "shares[$index].", $fields);
            if ($share !== null) {
                $shares[] = $share;
            }
        }
        $fields->done();
        \assert($key !== null && $data !== null);

        $record = $this->shares->rotate($auth, $id, $revision, $key, $data, $shares);

        return new JsonResponse($record, 200, ['ETag' => '"' . $record['revision'] . '"', 'Cache-Control' => 'no-store']);
    }
}
