<?php

declare(strict_types=1);

namespace Cms\Tests\Settings\Infrastructure\Persistence;

use Cms\Settings\Application\UpdateSiteSettings;
use Cms\Settings\Infrastructure\Persistence\DoctrineSiteSettingsRepository;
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
final class DoctrineSiteSettingsRepositoryTest extends TestCase
{
    #[Test]
    public function it_migrates_legacy_settings_and_persists_policy_opt_in(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement(
            'CREATE TABLE site_settings (id INTEGER PRIMARY KEY, site_name TEXT NOT NULL, default_locale TEXT NOT NULL, timezone TEXT NOT NULL, version INTEGER NOT NULL, updated_at TEXT NOT NULL)',
        );
        $connection->insert('site_settings', [
            'id' => 1,
            'site_name' => 'Existing Site',
            'default_locale' => 'en',
            'timezone' => 'UTC',
            'version' => 4,
            'updated_at' => '2026-11-25 12:00:00.000000',
        ]);

        $config = new ConfigurationArray([
            'migrations_paths' => ['Cms\\Migrations' => dirname(__DIR__, 4) . '/migrations'],
        ]);
        $migrations = DependencyFactory::fromConnection($config, new ExistingConnection($connection))->getMigrationRepository();
        $migration = $migrations->getMigration(new Version('Cms\\Migrations\\Version20261129100000'))->getMigration();
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement());
        }

        $repository = new DoctrineSiteSettingsRepository($connection);
        $stored = $repository->get();
        self::assertFalse($stored->requirePageApproval);
        self::assertSame(4, $stored->version);
        self::assertSame('Existing Site', $stored->siteName);

        $update = new UpdateSiteSettings($repository);
        $update('Existing Site', 'en', 'UTC', 4, true);
        self::assertTrue($repository->get()->requirePageApproval);

        $update('Renamed Site', 'en', 'UTC', 5);
        $updated = $repository->get();
        self::assertTrue($updated->requirePageApproval);
        self::assertSame('Renamed Site', $updated->siteName);
        self::assertSame(6, $updated->version);
    }
}
