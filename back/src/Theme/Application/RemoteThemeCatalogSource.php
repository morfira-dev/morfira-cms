<?php

declare(strict_types=1);

namespace Cms\Theme\Application;

interface RemoteThemeCatalogSource
{
    public function configured(): bool;

    /** @throws RemoteThemeCatalogUnavailable */
    public function read(): string;
}
