<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class LoginHandler implements RequestHandlerInterface
{
    public function __construct(private readonly LoginService $login)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $fields = new Fields(JsonBody::object($request), ['email', 'authKey', 'client', 'deviceToken']);
        $email = $fields->email();
        $authKey = $fields->string('authKey', '/^[A-Za-z0-9_-]{43}$/', 43, 43);
        $client = $fields->string('client', '/^[a-z0-9][a-z0-9-]{1,31}$/', 2, 32);
        $deviceToken = $fields->string('deviceToken', '/^[A-Za-z0-9_-]{32,256}$/', 32, 256, required: false);
        $fields->done();
        \assert($email !== null && $authKey !== null && $client !== null);

        $remote = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');

        return new JsonResponse(
            $this->login->login($email, $authKey, $client, $deviceToken, $remote),
            200,
            ['Cache-Control' => 'no-store'],
        );
    }
}
