<?php

declare(strict_types=1);

namespace Cms\Extensions\Application;

use Cms\Extensions\Domain\ExtensionInstallationConflict;

final readonly class ManageRemoteExtensions
{
    private const MAX_ITEMS = 50;

    public function __construct(private RemoteExtensionCatalogSource $source, private InstallDeclarativeExtension $installExtension)
    {
    }

    /** @return array{configured: bool, items: list<array{extension: ExtensionManifest, sha256: string, state: 'available'|'installed'|'conflict'}>} */
    public function list(): array
    {
        if (!$this->source->configured()) {
            return ['configured' => false, 'items' => []];
        }

        $bundles = $this->bundles();
        $states = $this->installExtension->installationStates($bundles);
        $items = [];
        foreach ($bundles as $id => $bundle) {
            $items[] = [
                'extension' => $bundle->extension,
                'sha256' => $bundle->digest(),
                'state' => $states[$id],
            ];
        }

        return ['configured' => true, 'items' => $items];
    }

    /** @return array{extension: ExtensionManifest, created: bool} */
    public function install(string $id, string $sha256): array
    {
        if (!DeclarativeExtensionBundle::isValidId($id) || preg_match('/\A[0-9a-f]{64}\z/', $sha256) !== 1) {
            throw new \InvalidArgumentException('A valid extension ID and SHA-256 digest are required.');
        }
        if (!$this->source->configured()) {
            throw new RemoteExtensionCatalogDisabled();
        }

        $bundle = $this->bundles()[$id] ?? throw new \OutOfBoundsException('The extension is no longer in the remote catalog.');
        if (!hash_equals($bundle->digest(), $sha256)) {
            throw new ExtensionInstallationConflict('The extension manifest changed. Reload the remote catalog and try again.');
        }

        return ($this->installExtension)($bundle);
    }

    /** @return array<string, DeclarativeExtensionBundle> */
    private function bundles(): array
    {
        $document = $this->source->read();
        try {
            $payload = json_decode($document, false, 8, JSON_THROW_ON_ERROR);
            if (!$payload instanceof \stdClass) {
                throw new \InvalidArgumentException();
            }
            $keys = array_keys(get_object_vars($payload));
            sort($keys);
            if ($keys !== ['formatVersion', 'items'] || $payload->formatVersion !== 1
                || !is_array($payload->items) || count($payload->items) > self::MAX_ITEMS) {
                throw new \InvalidArgumentException();
            }

            $bundles = [];
            foreach ($payload->items as $item) {
                if (!$item instanceof \stdClass) {
                    throw new \InvalidArgumentException();
                }
                $bundle = DeclarativeExtensionBundle::fromJsonObject($item);
                $id = $bundle->extension->id;
                if (isset($bundles[$id])) {
                    throw new \InvalidArgumentException();
                }
                $bundles[$id] = $bundle;
            }

            return $bundles;
        } catch (\JsonException|\InvalidArgumentException) {
            throw new RemoteExtensionCatalogUnavailable();
        }
    }
}
