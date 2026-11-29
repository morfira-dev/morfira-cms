<?php

declare(strict_types=1);

namespace Cms\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Record the page review authorizing a scheduled immutable revision.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE publishing_schedules ADD page_review_id CHAR(36) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Removing page review attribution could cause reviewed schedules to execute as ordinary schedules.');
    }
}
