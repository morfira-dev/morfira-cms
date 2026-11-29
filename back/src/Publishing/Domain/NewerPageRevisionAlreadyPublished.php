<?php

declare(strict_types=1);

namespace Cms\Publishing\Domain;

final class NewerPageRevisionAlreadyPublished extends \DomainException
{
    public function __construct()
    {
        parent::__construct('A newer revision of this page is already published.');
    }
}
