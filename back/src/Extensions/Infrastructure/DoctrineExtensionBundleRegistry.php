<?php

declare(strict_types=1);

namespace Cms\Extensions\Infrastructure;

use Cms\Extensions\Application\DeclarativeExtensionBundle;
use Cms\Extensions\Application\ExtensionBundleRegistry;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final readonly class DoctrineExtensionBundleRegistry implements ExtensionBundleRegistry
{
    public function __construct(private Connection $connection)
    {
    }

    public function all(): array
    {
        $rows = $this->connection->fetchFirstColumn('SELECT manifest FROM installed_extension_bundles ORDER BY id');

        return array_map(self::hydrate(...), $rows);
    }

    public function get(string $id): ?DeclarativeExtensionBundle
    {
        $document = $this->connection->fetchOne('SELECT manifest FROM installed_extension_bundles WHERE id = ?', [$id]);

        return $document === false ? null : self::hydrate($document);
    }

    public function add(DeclarativeExtensionBundle $bundle): bool
    {
        try {
            $this->connection->insert('installed_extension_bundles', [
                'id' => $bundle->extension->id,
                'manifest' => $bundle->canonicalJson(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    private static function hydrate(mixed $document): DeclarativeExtensionBundle
    {
        $payload = is_string($document) ? json_decode($document, false, 8, JSON_THROW_ON_ERROR) : null;
        if (!$payload instanceof \stdClass) {
            throw new \UnexpectedValueException('Installed extension manifest must be a JSON object.');
        }

        return DeclarativeExtensionBundle::fromJsonObject($payload);
    }
}
