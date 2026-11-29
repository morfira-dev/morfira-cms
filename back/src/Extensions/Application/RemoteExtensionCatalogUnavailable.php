<?php

declare(strict_types=1);

namespace Cms\Extensions\Application;

final class RemoteExtensionCatalogUnavailable extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The remote extension catalog is unavailable.');
    }
}
