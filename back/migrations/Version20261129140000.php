<?php

declare(strict_types=1);

namespace Cms\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store installed declarative extension bundles under immutable identifiers.';
    }

    public function up(Schema $schema): void
    {
        $sql = 'CREATE TABLE installed_extension_bundles (id VARCHAR(128) NOT NULL PRIMARY KEY, manifest TEXT NOT NULL)';
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $sql .= ' ENGINE=InnoDB';
        }
        $this->addSql($sql);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Removing installed extension identities would discard the immutable bundle history.');
    }
}
