<?php

declare(strict_types=1);

namespace Cms\Theme\Application;

use Cms\Theme\Domain\InstalledThemeManifest;
use Cms\Theme\Domain\ThemeInstallationConflict;

final readonly class ManageRemoteThemes
{
    private const MAX_ITEMS = 50;

    public function __construct(private RemoteThemeCatalogSource $source, private InstallTheme $installTheme)
    {
    }

    /** @return array{configured: bool, items: list<array{theme: ThemeView, sha256: string, state: 'available'|'installed'|'conflict'}>} */
    public function list(): array
    {
        if (!$this->source->configured()) {
            return ['configured' => false, 'items' => []];
        }

        $items = [];
        foreach ($this->manifests() as $manifest) {
            $items[] = [
                'theme' => ThemeView::fromInstalledManifest($manifest),
                'sha256' => self::digest($manifest),
                'state' => $this->installTheme->installationState($manifest),
            ];
        }

        return ['configured' => true, 'items' => $items];
    }

    /** @return array{theme: ThemeView, created: bool} */
    public function install(string $id, string $sha256): array
    {
        if (!InstalledThemeManifest::isValidId($id) || preg_match('/\A[0-9a-f]{64}\z/', $sha256) !== 1) {
            throw new \InvalidArgumentException('A valid theme ID and SHA-256 digest are required.');
        }
        if (!$this->source->configured()) {
            throw new RemoteThemeCatalogDisabled();
        }

        $manifest = $this->manifests()[$id] ?? throw new \OutOfBoundsException('The theme is no longer in the remote catalog.');
        if (!hash_equals(self::digest($manifest), $sha256)) {
            throw new ThemeInstallationConflict('The theme manifest changed. Reload the remote catalog and try again.');
        }

        return ($this->installTheme)($manifest);
    }

    /** @return array<string, InstalledThemeManifest> */
    private function manifests(): array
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

            $manifests = [];
            foreach ($payload->items as $item) {
                if (!$item instanceof \stdClass) {
                    throw new \InvalidArgumentException();
                }
                $palette = $item->palette ?? null;
                if (!$palette instanceof \stdClass) {
                    throw new \InvalidArgumentException();
                }
                $fields = get_object_vars($item);
                $fields['palette'] = get_object_vars($palette);
                $manifest = InstalledThemeManifest::fromArray($fields);
                if (isset($manifests[$manifest->id])) {
                    throw new \InvalidArgumentException();
                }
                $manifests[$manifest->id] = $manifest;
            }

            return $manifests;
        } catch (\JsonException|\InvalidArgumentException) {
            throw new RemoteThemeCatalogUnavailable();
        }
    }

    private static function digest(InstalledThemeManifest $manifest): string
    {
        return hash('sha256', json_encode($manifest->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
