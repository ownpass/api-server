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

final class UpdateAccountHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly AccountService $accounts)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        $body = JsonBody::object($request);
        $fields = new Fields($body, ['name', 'email', 'currentAuthKey', 'websiteIcons']);
        $name = $fields->string('name', min: 1, max: 100, required: false);
        $email = array_key_exists('email', $body) ? $fields->email() : null;
        $websiteIcons = $body['websiteIcons'] ?? null;
        if (array_key_exists('websiteIcons', $body) && !is_bool($websiteIcons)) {
            $fields->error('websiteIcons', 'Must be true or false');
        }
        if ($body === []) {
            $fields->error('body', 'Nothing to change');
        }
        $currentAuthKey = array_key_exists('currentAuthKey', $body) ? $fields->key32('currentAuthKey') : null;
        $fields->done();

        return new JsonResponse($this->accounts->update($auth, $name, $email, $currentAuthKey, is_bool($websiteIcons) ? $websiteIcons : null), 200, ['Cache-Control' => 'no-store']);
    }
}
