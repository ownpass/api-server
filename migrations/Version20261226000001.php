<?php

declare(strict_types=1);

namespace OwnPass\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use OwnPass\Database\SchemaDefinition;

/** Folders (crypto-spec 7.11). */
final class Version20261226000001 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add folders';
    }

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        foreach (SchemaDefinition::createSql($this->platform, ['folder_documents']) as $sql) {
            $this->addSql($sql);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE folder_documents');
    }
}
