<?php

declare(strict_types=1);

namespace Cms\Content\Domain;

final class PageReviewNotApproved extends \DomainException
{
    public function __construct()
    {
        parent::__construct('The page revision must be approved before it can be published from review.');
    }
}
