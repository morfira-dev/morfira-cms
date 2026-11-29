<?php

declare(strict_types=1);

namespace Cms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Store whether saving a reusable section refreshes linked drafts.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE content_reusable_sections ADD auto_sync_linked_drafts TINYINT(1) NOT NULL DEFAULT 0');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE content_reusable_sections DROP auto_sync_linked_drafts');
    }
}
