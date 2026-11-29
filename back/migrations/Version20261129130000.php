<?php

declare(strict_types=1);

namespace Cms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Persist data-only manifests for installed themes.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE installed_themes (id VARCHAR(64) NOT NULL PRIMARY KEY, manifest JSON NOT NULL)');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Installed theme manifests may be referenced by published snapshots.');
    }
}
