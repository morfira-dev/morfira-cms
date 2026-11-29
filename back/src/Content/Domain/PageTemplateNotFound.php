<?php

declare(strict_types=1);

namespace Cms\Content\Domain;

final class PageTemplateNotFound extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('Page template not found.');
    }
}
