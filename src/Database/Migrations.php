<?php

declare(strict_types=1);

namespace OwnPass\Database;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\MigratorConfiguration;

/** How Doctrine Migrations is set up, for bin/migrate and for the tests. */
final class Migrations
{
    public static function factory(Connection $db): DependencyFactory
    {
        return DependencyFactory::fromConnection(
            new ConfigurationArray(['migrations_paths' => ['OwnPass\\Migrations' => __DIR__ . '/../../migrations']]),
            new ExistingConnection($db),
        );
    }

    /** Brings the database up to date. Returns the number of migrations that this call applied. */
    public static function migrate(Connection $db): int
    {
        $factory = self::factory($db);
        $factory->getMetadataStorage()->ensureInitialized();
        $latest = $factory->getVersionAliasResolver()->resolveVersionAlias('latest');
        $plan = $factory->getMigrationPlanCalculator()->getPlanUntilVersion($latest);
        if (count($plan) === 0) {
            return 0;
        }
        $factory->getMigrator()->migrate($plan, (new MigratorConfiguration())->setAllOrNothing(true));

        return count($plan);
    }
}
