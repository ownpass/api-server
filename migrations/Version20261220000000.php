<?php

declare(strict_types=1);

namespace OwnPass\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use OwnPass\Database\SchemaDefinition;

/** The initial schema and the rows it starts with. */
final class Version20261220000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'The initial schema';
    }

    public function up(Schema $schema): void
    {
        foreach (SchemaDefinition::createSql($this->platform) as $sql) {
            $this->addSql($sql);
        }

        foreach (['control-panel' => 'Control panel', 'chrome-extension' => 'Chrome extension', 'firefox-extension' => 'Firefox extension', 'android-app' => 'Android app'] as $id => $name) {
            $this->addSql('INSERT INTO clients (id, name) VALUES (?, ?)', [$id, $name]);
        }
        $this->addSql('INSERT INTO sync_state (id, change_seq, tombstone_floor) VALUES (1, 0, 0)');
        $this->addSql("INSERT INTO locks (name) VALUES ('registration')");
    }
}
