<?php

declare(strict_types=1);

namespace Cms\Extensions\Application;

interface RemoteExtensionCatalogSource
{
    public function configured(): bool;

    /** @throws RemoteExtensionCatalogUnavailable */
    public function read(): string;
}
