<?php

declare(strict_types=1);

namespace OwnPass\Account;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\RateLimiter;
use OwnPass\Http\JsonBody;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class RegisterHandler implements RequestHandlerInterface
{
    public function __construct(
        private readonly RegisterRequestValidator $validator,
        private readonly AccountRegistrar $registrar,
        private readonly RateLimiter $limiter,
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->limiter->hit('register:ip:' . (string) ($request->getServerParams()['REMOTE_ADDR'] ?? ''), 10, 3600);

        $data = $this->validator->validate(JsonBody::object($request));

        return new JsonResponse($this->registrar->register($data), 201, ['Cache-Control' => 'no-store']);
    }
}
