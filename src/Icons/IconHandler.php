<?php

declare(strict_types=1);

namespace OwnPass\Icons;

use OwnPass\Account\AccountService;
use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use OwnPass\Http\ProblemException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** A POST, so that domains do not end up in the access logs of the server or a proxy. */
final class IconHandler implements RequestHandlerInterface
{
    public function __construct(private readonly TokenAuthenticator $auth, private readonly IconService $icons, private readonly bool $enabled, private readonly AccountService $accounts)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $auth = $this->auth->authenticate($request, ['access']);
        if (!$this->enabled) {
            throw new ProblemException(404, 'not_found', 'Not found');
        }
        $fields = new Fields(JsonBody::object($request), ['domain']);
        $domain = $fields->string('domain', max: 253);
        $fields->done();

        // A name that may not be asked has no icon, which is not a mistake of the client.
        $domain = Domain::normalize((string) $domain);
        // Turned off by the account: nothing is fetched, also for an app that asks anyway.
        $icon = $domain === null || !$this->accounts->wantsWebsiteIcons($auth) ? null : $this->icons->find($domain, $auth->accountId);

        return new JsonResponse(
            ['icon' => $icon === null ? null : ['type' => $icon->type, 'data' => base64_encode($icon->bytes)]],
            200,
            ['Cache-Control' => 'no-store'],
        );
    }
}
