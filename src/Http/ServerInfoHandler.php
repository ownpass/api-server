<?php

declare(strict_types=1);

namespace OwnPass\Http;

use Laminas\Diactoros\Response\JsonResponse;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ServerInfoHandler implements RequestHandlerInterface
{
    public const VERSION = '1.0.0-dev';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $statement = $this->pdo->query('SELECT EXISTS (SELECT 1 FROM accounts)');
        \assert($statement !== false);
        $exists = $statement->fetchColumn();

        return new JsonResponse([
            'name' => 'OwnPass',
            'version' => self::VERSION,
            'apiVersion' => 1,
            'setupRequired' => !$exists,
            'registration' => 'invitation',
            'cryptoSuite' => 1,
            'limits' => ['maxKeyLength' => 1024, 'maxDataLength' => 131072, 'tombstoneRetentionDays' => 90],
        ]);
    }
}
