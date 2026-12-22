<?php

declare(strict_types=1);

namespace OwnPass\Emergency;

use Laminas\Diactoros\Response\EmptyResponse;
use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Auth\AuthContext;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\Fields;
use OwnPass\Http\JsonBody;
use OwnPass\Http\PathId;
use OwnPass\Http\ProblemException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** The /v1/emergency-access endpoints, one instance for each. */
final class EmergencyHandler implements RequestHandlerInterface
{
    private const PAGE = 100;

    /** @param \Closure(ServerRequestInterface, AuthContext): ResponseInterface $action */
    private function __construct(private readonly TokenAuthenticator $auth, private readonly \Closure $action)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return ($this->action)($request, $this->auth->authenticate($request, ['access']));
    }

    public static function list(TokenAuthenticator $auth, EmergencyService $emergency): self
    {
        return new self($auth, static fn (ServerRequestInterface $request, AuthContext $who): ResponseInterface => self::json($emergency->list($who)));
    }

    public static function create(TokenAuthenticator $auth, EmergencyService $emergency): self
    {
        return new self($auth, static function (ServerRequestInterface $request, AuthContext $who) use ($emergency): ResponseInterface {
            $fields = new Fields(JsonBody::object($request), ['currentAuthKey', 'id', 'contactId', 'waitDays', 'key']);
            $current = $fields->key32('currentAuthKey');
            $id = $fields->uuid('id');
            $contact = $fields->uuid('contactId');
            $days = $fields->integer('waitDays', EmergencyService::MIN_WAIT_DAYS, EmergencyService::MAX_WAIT_DAYS);
            $key = $fields->encString('key');
            $fields->done();
            \assert($current !== null && $id !== null && $contact !== null && $days !== null && $key !== null);
            if (strlen($key) > 1024) {
                throw new ProblemException(413, 'too_large', 'The key is too large');
            }

            return self::json($emergency->create($who, $current, $id, $contact, $days, $key), 201);
        });
    }

    public static function update(TokenAuthenticator $auth, EmergencyService $emergency): self
    {
        return new self($auth, static function (ServerRequestInterface $request, AuthContext $who) use ($emergency): ResponseInterface {
            $id = PathId::uuid($request, 'grantId');
            $fields = new Fields(JsonBody::object($request), ['currentAuthKey', 'waitDays']);
            $current = $fields->key32('currentAuthKey');
            $days = $fields->integer('waitDays', EmergencyService::MIN_WAIT_DAYS, EmergencyService::MAX_WAIT_DAYS);
            $fields->done();
            \assert($current !== null && $days !== null);

            return self::json($emergency->update($who, $id, $current, $days));
        });
    }

    public static function delete(TokenAuthenticator $auth, EmergencyService $emergency): self
    {
        return new self($auth, static function (ServerRequestInterface $request, AuthContext $who) use ($emergency): ResponseInterface {
            $emergency->delete($who, PathId::uuid($request, 'grantId'));

            return new EmptyResponse(204);
        });
    }

    public static function requestAccess(TokenAuthenticator $auth, EmergencyService $emergency): self
    {
        return new self($auth, static fn (ServerRequestInterface $request, AuthContext $who): ResponseInterface => self::json($emergency->request($who, PathId::uuid($request, 'grantId'))));
    }

    public static function cancel(TokenAuthenticator $auth, EmergencyService $emergency): self
    {
        return new self($auth, static fn (ServerRequestInterface $request, AuthContext $who): ResponseInterface => self::json($emergency->cancel($who, PathId::uuid($request, 'grantId'))));
    }

    public static function refuse(TokenAuthenticator $auth, EmergencyService $emergency): self
    {
        return new self($auth, static fn (ServerRequestInterface $request, AuthContext $who): ResponseInterface => self::json($emergency->refuse($who, PathId::uuid($request, 'grantId'))));
    }

    public static function vault(TokenAuthenticator $auth, EmergencyService $emergency): self
    {
        return new self($auth, static function (ServerRequestInterface $request, AuthContext $who) use ($emergency): ResponseInterface {
            $query = $request->getQueryParams();
            $after = $query['after'] ?? null;
            if ($after !== null && (!is_string($after) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $after) !== 1)) {
                throw new ProblemException(400, 'validation_failed', 'Validation failed', [['field' => 'after', 'message' => 'Must be a record id']]);
            }
            $limit = filter_var($query['limit'] ?? self::PAGE, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::PAGE]]);
            if ($limit === false) {
                throw new ProblemException(400, 'validation_failed', 'Validation failed', [['field' => 'limit', 'message' => 'Must be a whole number from 1 to ' . self::PAGE]]);
            }

            return self::json($emergency->vault($who, PathId::uuid($request, 'grantId'), $after, $limit));
        });
    }

    /** @param array<string, mixed> $body */
    private static function json(array $body, int $status = 200): ResponseInterface
    {
        return new JsonResponse($body, $status, ['Cache-Control' => 'no-store']);
    }
}
