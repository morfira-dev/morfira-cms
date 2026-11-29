<?php

declare(strict_types=1);

namespace Cms\Shared\Infrastructure;

final class PinnedHttpsCatalogUnavailable extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('The pinned HTTPS catalog is unavailable.');
    }
}
