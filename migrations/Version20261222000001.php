<?php

declare(strict_types=1);

namespace OwnPass\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use OwnPass\Database\SchemaDefinition;

/** Trusted contacts (crypto-spec 7.10). */
final class Version20261222000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add emergency access';
    }

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        foreach (SchemaDefinition::createSql($this->platform, ['emergency_grants']) as $sql) {
            $this->addSql($sql);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE emergency_grants');
    }
}
