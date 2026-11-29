<?php

declare(strict_types=1);

namespace Cms\Extensions\Application;

interface ExtensionBundleRegistry
{
    /** @return list<DeclarativeExtensionBundle> */
    public function all(): array;

    public function get(string $id): ?DeclarativeExtensionBundle;

    /** Returns false when the bundle ID already exists. */
    public function add(DeclarativeExtensionBundle $bundle): bool;
}
