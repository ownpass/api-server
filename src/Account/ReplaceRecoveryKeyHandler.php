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

final class ReplaceRecoveryKeyHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly AccountService $accounts)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $fields = new Fields(JsonBody::object($request), ['currentAuthKey', 'recoveryAuthKey', 'recoveryProtectedVaultKey']);
        $current = $fields->key32('currentAuthKey');
        $recoveryKey = $fields->key32('recoveryAuthKey');
        $vault = $fields->encString('recoveryProtectedVaultKey');
        $fields->done();
        \assert($current !== null && $recoveryKey !== null && $vault !== null);
        $this->accounts->replaceRecoveryKey($auth, $current, $recoveryKey, $vault);

        return new EmptyResponse(204);
    }
}
