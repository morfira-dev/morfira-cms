<?php

declare(strict_types=1);

namespace Cms\Extensions\Application;

use Cms\Extensions\Domain\ExtensionInstallationConflict;
use Cms\Theme\Application\InstallTheme;
use Cms\Theme\Domain\ThemeInstallationConflict;

final readonly class InstallDeclarativeExtension
{
    public function __construct(
        private ExtensionCatalog $trusted,
        private ExtensionBundleRegistry $installed,
        private ExtensionInstallTransaction $transaction,
        private InstallTheme $installTheme,
    ) {
    }

    /** @return array{extension: ExtensionManifest, created: bool} */
    public function __invoke(DeclarativeExtensionBundle $bundle): array
    {
        if (isset($this->trustedIdentifiers()[$bundle->extension->id])) {
            throw new ExtensionInstallationConflict('The extension ID belongs to a trusted extension.');
        }

        $created = $this->transaction->run(function () use ($bundle): bool {
            if (!$this->installed->add($bundle)) {
                $existing = $this->installed->get($bundle->extension->id);
                if ($existing === null || !hash_equals($existing->digest(), $bundle->digest())) {
                    throw new ExtensionInstallationConflict('The extension ID is already installed with a different manifest.');
                }

                return false;
            }

            foreach ($bundle->themes as $theme) {
                try {
                    ($this->installTheme)($theme);
                } catch (ThemeInstallationConflict) {
                    throw new ExtensionInstallationConflict(sprintf('The bundled theme "%s" conflicts with an existing theme.', $theme->id));
                }
            }

            return true;
        });

        return ['extension' => $bundle->extension, 'created' => $created];
    }

    /**
     * @param array<string, DeclarativeExtensionBundle> $bundles
     * @return array<string, 'available'|'installed'|'conflict'>
     */
    public function installationStates(array $bundles): array
    {
        if ($bundles === []) {
            return [];
        }

        $trusted = $this->trustedIdentifiers();
        $installed = [];
        foreach ($this->installed->all() as $bundle) {
            $installed[$bundle->extension->id] = $bundle->digest();
        }

        $states = [];
        $themes = [];
        $themeBundles = [];
        foreach ($bundles as $id => $bundle) {
            if (isset($trusted[$id])) {
                $states[$id] = 'conflict';
            } elseif (isset($installed[$id])) {
                $states[$id] = hash_equals($installed[$id], $bundle->digest()) ? 'installed' : 'conflict';
            } else {
                $states[$id] = 'available';
                foreach ($bundle->themes as $theme) {
                    $themes[] = $theme;
                    $themeBundles[] = $id;
                }
            }
        }
        foreach ($this->installTheme->installationStates($themes) as $index => $state) {
            if ($state === 'conflict') {
                $states[$themeBundles[$index]] = 'conflict';
            }
        }

        return $states;
    }

    /** @return array<string, true> */
    private function trustedIdentifiers(): array
    {
        $identifiers = [];
        foreach ($this->trusted->all() as $extension) {
            $identifiers[$extension->id] = true;
        }

        return $identifiers;
    }
}
