<?php

declare(strict_types=1);

namespace Cms\Theme\Domain;

interface InstalledThemeRepository
{
    /** @return list<InstalledThemeManifest> */
    public function all(): array;

    public function get(string $id, bool $currentRead = false): ?InstalledThemeManifest;

    /** Returns false when the ID is already installed. */
    public function add(InstalledThemeManifest $manifest): bool;
}
