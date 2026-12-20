<?php

declare(strict_types=1);

namespace OwnPass\Http;

use Laminas\Diactoros\Response\JsonResponse;
use Doctrine\DBAL\Connection;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ServerInfoHandler implements RequestHandlerInterface
{
    public const VERSION = '1.0.0-dev';

    public function __construct(private readonly Connection $db)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $exists = $this->db->fetchOne('SELECT EXISTS (SELECT 1 FROM accounts)');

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
