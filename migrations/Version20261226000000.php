<?php

declare(strict_types=1);

namespace OwnPass\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/** Lets an account turn website icons off. */
final class Version20261226000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add the website icons setting of an account';
    }

    public function isTransactional(): bool
    {
        return !$this->platform instanceof AbstractMySQLPlatform;
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('accounts')->addColumn('website_icons', Types::BOOLEAN, ['default' => true]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('accounts')->dropColumn('website_icons');
    }
}
