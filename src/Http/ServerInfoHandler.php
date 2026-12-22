<?php

declare(strict_types=1);

namespace OwnPass\Http;

use Laminas\Diactoros\Response\JsonResponse;
use Doctrine\DBAL\Connection;
use OwnPass\Emergency\EmergencyConfig;
use OwnPass\Icons\IconConfig;
use OwnPass\Maintenance;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class ServerInfoHandler implements RequestHandlerInterface
{
    public function __construct(private readonly Connection $db)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $exists = $this->db->fetchOne('SELECT EXISTS (SELECT 1 FROM accounts)');

        return new JsonResponse([
            'name' => 'OwnPass',
            // Set when the image is built: the release version, or "edge" for a build of master.
            'version' => getenv('OWNPASS_VERSION') ?: 'dev',
            'apiVersion' => 1,
            'setupRequired' => !$exists,
            'registration' => 'invitation',
            'cryptoSuite' => 1,
            'emergencyAccess' => EmergencyConfig::enabledFromEnvironment(),
            'icons' => IconConfig::enabledFromEnvironment(),
            'limits' => [
                'maxKeyLength' => 1024,
                'maxDataLength' => 131072,
                'tombstoneRetentionDays' => Maintenance::tombstoneRetentionDaysFromEnvironment(),
            ],
        ]);
    }
}
