<?php

declare(strict_types=1);

namespace OwnPass\Directory;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use OwnPass\Http\Paging;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class SearchDirectoryHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly DirectoryService $directory)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $page = Paging::read($request, ['query']);
        $fields = new Fields($page['query'], ['limit', 'cursor', 'query']);
        $query = $fields->string('query', min: 0, max: 100, required: false);
        $fields->done();

        return new JsonResponse($this->directory->search($auth, $query, $page['limit'], $page['cursor']), 200, ['Cache-Control' => 'no-store']);
    }
}
