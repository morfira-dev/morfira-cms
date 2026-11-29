<?php

declare(strict_types=1);

namespace Cms\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store immutable page starter templates captured from saved drafts.';
    }

    public function up(Schema $schema): void
    {
        $sql = <<<'SQL'
CREATE TABLE content_page_templates (
    id CHAR(36) NOT NULL PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    source_locale VARCHAR(16) NOT NULL,
    block_count INT NOT NULL,
    theme VARCHAR(64) NOT NULL,
    template VARCHAR(64) NOT NULL,
    blocks JSON NOT NULL,
    created_at DATETIME(6) NOT NULL,
    CONSTRAINT uniq_content_page_template_name UNIQUE (name)
)
SQL;
        if ($this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $sql .= ' DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB';
        }
        $this->addSql($sql);
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Page templates have no prior storage representation.');
    }
}
