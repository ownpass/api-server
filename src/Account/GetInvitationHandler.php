<?php

declare(strict_types=1);

namespace OwnPass\Account;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class GetInvitationHandler implements RequestHandlerInterface
{
    public function __construct(private readonly AccountService $accounts)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $fields = new Fields($query, ['token']);
        $token = $fields->string('token', '/^[A-Za-z0-9_-]{32,256}$/', 32, 256);
        $fields->done();
        \assert($token !== null);

        $remote = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');

        return new JsonResponse($this->accounts->invitation($token, $remote), 200, ['Cache-Control' => 'no-store']);
    }
}
