<?php

declare(strict_types=1);

namespace Cms\Extensions\Infrastructure;

use Cms\Extensions\Application\ExtensionBundleRegistry;
use Cms\Extensions\Application\ExtensionCatalog;

final readonly class CompositeExtensionCatalog implements ExtensionCatalog
{
    public function __construct(private RegisteredExtensionCatalog $trusted, private ExtensionBundleRegistry $installed)
    {
    }

    public function all(): array
    {
        $extensions = [];
        foreach ($this->trusted->all() as $extension) {
            $extensions[$extension->id] = $extension;
        }
        foreach ($this->installed->all() as $bundle) {
            $extensions[$bundle->extension->id] ??= $bundle->extension;
        }
        ksort($extensions, SORT_STRING);

        return array_values($extensions);
    }
}
