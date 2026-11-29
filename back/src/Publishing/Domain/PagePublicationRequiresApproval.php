<?php

declare(strict_types=1);

namespace Cms\Publishing\Domain;

final class PagePublicationRequiresApproval extends \DomainException
{
    public const ERROR_CODE = 'page_approval_required';

    public function __construct()
    {
        parent::__construct('This page revision requires approval before publication.');
    }
}
