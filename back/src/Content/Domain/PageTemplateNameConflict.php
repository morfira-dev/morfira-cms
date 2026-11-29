<?php

declare(strict_types=1);

namespace Cms\Content\Domain;

final class PageTemplateNameConflict extends \DomainException
{
    public function __construct()
    {
        parent::__construct('A page template with that name already exists.');
    }
}
