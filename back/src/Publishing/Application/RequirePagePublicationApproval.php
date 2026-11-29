<?php

declare(strict_types=1);

namespace Cms\Publishing\Application;

use Cms\Content\Application\ManagePageReviews;
use Cms\Content\Domain\PageId;
use Cms\Publishing\Domain\PagePublicationRequiresApproval;
use Cms\Settings\Application\GetSiteSettings;
use Cms\Settings\Application\SiteSettingsView;

final readonly class RequirePagePublicationApproval
{
    public function __construct(private GetSiteSettings $siteSettings, private ManagePageReviews $reviews)
    {
    }

    public function __invoke(PageId $pageId, int $revision, ?SiteSettingsView $settings = null): void
    {
        $settings ??= ($this->siteSettings)();
        if ($settings->requirePageApproval && !$this->reviews->isApproved($pageId, $revision)) {
            throw new PagePublicationRequiresApproval();
        }
    }
}
