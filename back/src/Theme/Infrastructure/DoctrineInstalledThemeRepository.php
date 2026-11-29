<?php

declare(strict_types=1);

namespace Cms\Theme\Infrastructure;

use Cms\Theme\Domain\InstalledThemeManifest;
use Cms\Theme\Domain\InstalledThemeRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;

final readonly class DoctrineInstalledThemeRepository implements InstalledThemeRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT manifest FROM installed_themes ORDER BY id ASC');

        return array_map(static fn (array $row): InstalledThemeManifest => self::hydrate($row['manifest']), $rows);
    }

    public function get(string $id, bool $currentRead = false): ?InstalledThemeManifest
    {
        $sql = 'SELECT manifest FROM installed_themes WHERE id = ?';
        if ($currentRead && $this->connection->isTransactionActive()
            && $this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            $sql .= ' LOCK IN SHARE MODE';
        }
        $manifest = $this->connection->fetchOne($sql, [$id]);

        return $manifest === false ? null : self::hydrate($manifest);
    }

    public function add(InstalledThemeManifest $manifest): bool
    {
        try {
            $this->connection->insert('installed_themes', [
                'id' => $manifest->id,
                'manifest' => json_encode($manifest->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private static function hydrate(mixed $manifest): InstalledThemeManifest
    {
        $payload = is_string($manifest) ? json_decode($manifest, true, flags: JSON_THROW_ON_ERROR) : null;
        if (!is_array($payload)) {
            throw new \UnexpectedValueException('Installed theme manifest must be a JSON object.');
        }

        return InstalledThemeManifest::fromArray($payload);
    }
}
