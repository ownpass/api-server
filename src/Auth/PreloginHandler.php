<?php

declare(strict_types=1);

namespace OwnPass\Auth;

use Laminas\Diactoros\Response\JsonResponse;
use OwnPass\Http\Fields;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Crypto-spec 5.3 step 1: the same answer shape, headers and work for known and unknown addresses. */
final class PreloginHandler implements RequestHandlerInterface
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly RateLimiter $limiter,
        private readonly string $serverSecret,
    ) {
    }

    public static function fakeSalt(string $serverSecret, string $email): string
    {
        return bin2hex(substr(hash_hmac('sha256', 'prelogin:' . strtolower($email), $serverSecret, true), 0, 16));
    }

    /**
     * Fixes the order of the keys, so a stored configuration cannot be told from a fake one by its JSON.
     *
     * @param array<string, mixed> $kdf
     * @return array<string, mixed>
     */
    public static function ordered(array $kdf): array
    {
        $out = [];
        foreach (['version', 'algorithm', 'memoryKiB', 'iterations', 'parallelism', 'salt'] as $key) {
            $out[$key] = $kdf[$key] ?? null;
        }

        return $out;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $remote = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? '');
        $this->limiter->hit('prelogin:ip:' . $remote, 60, 60);

        $fields = new Fields($request->getQueryParams(), ['email']);
        $email = $fields->email();
        $fields->done();
        \assert($email !== null);
        $this->limiter->hit('prelogin:email:' . strtolower($email), 30, 60);

        $kdf = [
            'version' => 1, 'algorithm' => 'argon2id', 'memoryKiB' => 65536, 'iterations' => 3, 'parallelism' => 1,
            'salt' => self::fakeSalt($this->serverSecret, $email),
        ];
        $statement = $this->pdo->prepare('SELECT kdf FROM accounts WHERE email = ?');
        $statement->execute([$email]);
        $stored = $statement->fetchColumn();
        if (is_string($stored)) {
            $kdf = self::ordered(json_decode($stored, true, flags: JSON_THROW_ON_ERROR));
        }

        return new JsonResponse(['kdf' => $kdf], 200, ['Cache-Control' => 'no-store']);
    }
}
