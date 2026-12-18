<?php

declare(strict_types=1);

namespace OwnPass\Account;

use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ChangePasswordHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly AccountService $accounts)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $fields = new Fields(JsonBody::object($request), ['currentAuthKey', 'kdf', 'authKey', 'protectedVaultKey']);
        $current = $fields->key32('currentAuthKey');
        $kdf = $fields->kdf();
        $key = $fields->key32('authKey');
        $vault = $fields->encString('protectedVaultKey');
        $fields->done();
        \assert($current !== null && $kdf !== null && $key !== null && $vault !== null);
        $this->accounts->changePassword($auth, $current, $kdf, $key, $vault);

        return new EmptyResponse(204);
    }
}
