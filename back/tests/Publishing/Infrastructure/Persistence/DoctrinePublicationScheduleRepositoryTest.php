<?php

declare(strict_types=1);

namespace Cms\Tests\Publishing\Infrastructure\Persistence;

use Cms\Publishing\Domain\PublicationScheduleStatus;
use Cms\Publishing\Domain\PublicationTarget;
use Cms\Publishing\Infrastructure\Persistence\DoctrinePublicationScheduleRepository;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
final class DoctrinePublicationScheduleRepositoryTest extends TestCase
{
    #[Test]
    public function legacy_rows_keep_their_meaning_and_stale_completions_preserve_replacements(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement(<<<'SQL'
CREATE TABLE publishing_schedules (
    id TEXT PRIMARY KEY, target_type TEXT NOT NULL, target_id TEXT NOT NULL,
    source_version INTEGER NOT NULL, scheduled_at TEXT NOT NULL, status TEXT NOT NULL,
    failure_reason TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL
)
SQL);
        $scheduleId = '763ea236-72b3-47d7-a33d-bb73ebdb0548';
        $reviewId = '255a0229-c1f7-444d-b9cc-2e6392b2e9ec';
        $pageId = 'cd13d1d9-b1d0-4187-a3d7-f3f4045a9723';
        $connection->insert('publishing_schedules', [
            'id' => $scheduleId,
            'target_type' => 'page',
            'target_id' => $pageId,
            'source_version' => 1,
            'scheduled_at' => '2026-11-29 11:00:00.000000',
            'status' => 'pending',
            'created_at' => '2026-11-29 10:00:00.000000',
            'updated_at' => '2026-11-29 10:00:00.000000',
        ]);

        $config = new ConfigurationArray([
            'migrations_paths' => ['Cms\\Migrations' => dirname(__DIR__, 4) . '/migrations'],
        ]);
        $migrations = DependencyFactory::fromConnection($config, new ExistingConnection($connection))->getMigrationRepository();
        $migration = $migrations->getMigration(new Version('Cms\\Migrations\\Version20261129110000'))->getMigration();
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement());
        }

        $repository = new DoctrinePublicationScheduleRepository($connection);
        $legacy = $repository->find(PublicationTarget::Page, $pageId);
        self::assertNotNull($legacy);
        self::assertSame(1, $legacy->sourceVersion);
        self::assertNull($legacy->pageReviewId);

        $connection->update('publishing_schedules', [
            'page_review_id' => $reviewId,
            'source_version' => 2,
            'updated_at' => '2026-11-29 10:30:00.000000',
        ], ['id' => $scheduleId]);
        $now = new \DateTimeImmutable('2026-11-29T11:15:00Z');
        self::assertFalse($repository->transitionPending($legacy, $legacy->complete($now)));
        [$reviewed] = $repository->due($now, 1);
        self::assertSame(2, $reviewed->sourceVersion);
        self::assertSame($reviewId, $reviewed->pageReviewId);

        self::assertTrue($repository->transitionPending($reviewed, $reviewed->complete($now)));
        $completed = $repository->find(PublicationTarget::Page, $pageId);
        self::assertSame(PublicationScheduleStatus::Completed, $completed?->status);
        self::assertSame($reviewId, $completed->pageReviewId);
        self::assertFalse($repository->transitionPending($reviewed, $reviewed->fail('Stale worker', $now)));
    }
}
