<?php

declare(strict_types=1);

namespace OwnPass\Account;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class StartRecoveryHandler implements RequestHandlerInterface
{
    public function __construct(private readonly RecoveryService $recovery)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $fields = new Fields(JsonBody::object($request), ['email', 'recoveryAuthKey']);
        $email = $fields->email();
        $proof = $fields->key32('recoveryAuthKey');
        $fields->done();
        \assert($email !== null && $proof !== null);

        $remote = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');

        return new JsonResponse($this->recovery->start($email, $proof, $remote), 200, ['Cache-Control' => 'no-store']);
    }
}
