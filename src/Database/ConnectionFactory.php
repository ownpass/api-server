<?php

declare(strict_types=1);

namespace OwnPass\Database;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;

/** Makes the database connection from a URL: "sqlite:////data/ownpass.sqlite" or "postgresql://db/ownpass". */
final class ConnectionFactory
{
    /** A user name and password given separately need no escaping, unlike those inside the URL. */
    public static function create(string $url, string $user = '', string $password = ''): Connection
    {
        $params = (new DsnParser(['postgresql' => 'pdo_pgsql', 'sqlite' => 'pdo_sqlite']))->parse($url);
        if ($user !== '') {
            $params['user'] = $user;
        }
        if ($password !== '') {
            $params['password'] = $password;
        }

        return DriverManager::getConnection($params, (new Configuration())->setMiddlewares([new ConnectionSetup()]));
    }

    public static function fromEnvironment(): Connection
    {
        return self::create((string) getenv('DATABASE_URL'), (string) getenv('DATABASE_USER'), (string) getenv('DATABASE_PASSWORD'));
    }
}
