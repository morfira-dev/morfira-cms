<?php

declare(strict_types=1);

namespace Cms\Theme\Application;

use Cms\Theme\Domain\InstalledThemeManifest;
use Cms\Theme\Domain\InstalledThemeRepository;
use Cms\Theme\Domain\ThemeInstallationConflict;

final readonly class InstallTheme
{
    public function __construct(private ThemeCatalog $builtInThemes, private InstalledThemeRepository $installedThemes)
    {
    }

    /** @return array{theme: ThemeView, created: bool} */
    public function __invoke(InstalledThemeManifest $manifest): array
    {
        if ($this->isBuiltIn($manifest->id)) {
            throw new ThemeInstallationConflict('The theme ID belongs to a built-in theme.');
        }

        $created = $this->installedThemes->add($manifest);
        if (!$created && $this->installedThemes->get($manifest->id, currentRead: true)?->equals($manifest) !== true) {
            throw new ThemeInstallationConflict('The theme ID is already installed with a different manifest.');
        }

        return ['theme' => ThemeView::fromInstalledManifest($manifest), 'created' => $created];
    }

    /** @return 'available'|'installed'|'conflict' */
    public function installationState(InstalledThemeManifest $manifest): string
    {
        return $this->isBuiltIn($manifest->id)
            ? 'conflict'
            : self::stateFromInstalled($manifest, $this->installedThemes->get($manifest->id));
    }

    /**
     * @param list<InstalledThemeManifest> $manifests
     * @return list<'available'|'installed'|'conflict'>
     */
    public function installationStates(array $manifests): array
    {
        if ($manifests === []) {
            return [];
        }

        $builtIn = $this->builtInIdentifiers();
        $installed = [];
        foreach ($this->installedThemes->all() as $theme) {
            $installed[$theme->id] = $theme;
        }

        return array_map(static fn (InstalledThemeManifest $manifest): string => isset($builtIn[$manifest->id])
            ? 'conflict'
            : self::stateFromInstalled($manifest, $installed[$manifest->id] ?? null), $manifests);
    }

    /** @return 'available'|'installed'|'conflict' */
    private static function stateFromInstalled(InstalledThemeManifest $manifest, ?InstalledThemeManifest $installed): string
    {
        return $installed === null ? 'available' : ($installed->equals($manifest) ? 'installed' : 'conflict');
    }

    private function isBuiltIn(string $id): bool
    {
        return isset($this->builtInIdentifiers()[$id]);
    }

    /** @return array<string, true> */
    private function builtInIdentifiers(): array
    {
        $identifiers = [];
        foreach ($this->builtInThemes->all() as $theme) {
            $identifiers[$theme->id] = true;
        }

        return $identifiers;
    }
}
