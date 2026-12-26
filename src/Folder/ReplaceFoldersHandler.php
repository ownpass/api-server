<?php

declare(strict_types=1);

namespace OwnPass\Folder;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use OwnPass\Http\ProblemException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ReplaceFoldersHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly FolderService $folders)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $body = JsonBody::object($request);
        if (is_string($body['data'] ?? null) && strlen($body['data']) > FolderService::MAX_DATA_LENGTH) {
            throw new ProblemException(413, 'too_large', 'The folders are too large to store', [['field' => 'data', 'message' => 'Too long']]);
        }
        $fields = new Fields($body, ['data', 'expectedRevision']);
        // Larger than the key and record values that encString() allows, so its shape is checked here.
        $data = $fields->string('data', '/^1\.[A-Za-z0-9_-]{16}\.[A-Za-z0-9_-]{22,}$/D', 1, FolderService::MAX_DATA_LENGTH);
        $revision = $fields->integer('expectedRevision', 0, 2147483646);
        $fields->done();
        \assert($data !== null && $revision !== null);

        return new JsonResponse(['revision' => $this->folders->replace($auth, $revision, $data)], 200, ['Cache-Control' => 'no-store']);
    }
}
