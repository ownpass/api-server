<?php

declare(strict_types=1);

namespace OwnPass\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Registers the command line client, so it can log in. */
final class Version20261222000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Register the command line client';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("INSERT INTO clients (id, name) VALUES ('cli', 'Command line')");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("DELETE FROM clients WHERE id = 'cli'");
    }
}
