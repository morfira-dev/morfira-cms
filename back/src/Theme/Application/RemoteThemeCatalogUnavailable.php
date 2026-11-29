<?php

declare(strict_types=1);

namespace Cms\Theme\Application;

final class RemoteThemeCatalogUnavailable extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The remote theme catalog is unavailable.');
    }
}
