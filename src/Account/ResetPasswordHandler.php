<?php

declare(strict_types=1);

namespace OwnPass\Account;

use Laminas\Diactoros\Response\EmptyResponse;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ResetPasswordHandler implements RequestHandlerInterface
{
    public function __construct(private readonly RecoveryService $recovery)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $fields = new Fields(JsonBody::object($request), ['email', 'recoveryAuthKey', 'mfaCode', 'kdf', 'authKey', 'protectedVaultKey']);
        $email = $fields->email();
        $proof = $fields->key32('recoveryAuthKey');
        $code = $fields->string('mfaCode', min: 6, max: 32, required: false);
        $kdf = $fields->kdf();
        $authKey = $fields->key32('authKey');
        $vault = $fields->encString('protectedVaultKey');
        $fields->done();
        \assert($email !== null && $proof !== null && $kdf !== null && $authKey !== null && $vault !== null);

        $remote = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');
        $this->recovery->reset($email, $proof, $code, $kdf, $authKey, $vault, $remote);

        return new EmptyResponse(204);
    }
}
