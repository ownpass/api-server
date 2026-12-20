<?php

declare(strict_types=1);

namespace OwnPass\Database;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection as DriverConnection;
use Doctrine\DBAL\Driver\Middleware;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use SensitiveParameter;

/** What has to be said on every new connection, per database. It runs when the connection is first used. */
final class ConnectionSetup implements Middleware
{
    private const STATEMENTS = [
        'pdo_pgsql' => ["SET TIME ZONE 'UTC'"],
        // Like Postgres: a statement sees what others committed before it, and no gap locks that cause deadlocks.
        'pdo_mysql' => ["SET time_zone = '+00:00'", "SET SESSION transaction_isolation = 'READ-COMMITTED'"],
        // Wait for a writer instead of failing, enforce foreign keys, and let reads go on during a write.
        'pdo_sqlite' => ['PRAGMA busy_timeout = 10000', 'PRAGMA foreign_keys = ON', 'PRAGMA journal_mode = WAL'],
    ];

    public function wrap(Driver $driver): Driver
    {
        return new class ($driver, self::STATEMENTS) extends AbstractDriverMiddleware {
            /** @param array<string, list<string>> $statements */
            public function __construct(Driver $driver, private readonly array $statements)
            {
                parent::__construct($driver);
            }

            public function connect(#[SensitiveParameter] array $params): DriverConnection
            {
                $connection = parent::connect($params);
                foreach ($this->statements[$params['driver'] ?? ''] ?? [] as $statement) {
                    $connection->exec($statement);
                }

                return $connection;
            }
        };
    }
}
