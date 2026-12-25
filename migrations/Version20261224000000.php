<?php

declare(strict_types=1);

namespace OwnPass\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Lets the iOS app log in. */
final class Version20261224000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Register the iOS app as a client';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('INSERT INTO clients (id, name) VALUES (?, ?)', ['ios-app', 'iOS app']);
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DELETE FROM clients WHERE id = ?', ['ios-app']);
    }
}
