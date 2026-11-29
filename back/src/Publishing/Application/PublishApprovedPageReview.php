<?php

declare(strict_types=1);

namespace Cms\Publishing\Application;

use Cms\Content\Application\ManagePageReviews;
use Cms\Publishing\Application\PublishPage\PublishPage;

final readonly class PublishApprovedPageReview
{
    public function __construct(private ManagePageReviews $reviews, private PublishPage $publishPage)
    {
    }

    public function __invoke(string $reviewId): PublishedPageView
    {
        $approved = $this->reviews->approvedRevision($reviewId);

        return $this->publishPage->publishReviewedRevision($approved['pageId'], $approved['revision']);
    }

    public function publishScheduled(string $reviewId, string $pageId, int $sourceVersion): void
    {
        $approved = $this->reviews->approvedRevision($reviewId);
        if ($approved['pageId']->value !== $pageId || $approved['revision']->revision !== $sourceVersion) {
            throw new \DomainException('The page review no longer matches the scheduled page revision.');
        }

        $this->publishPage->publishReviewedRevision($approved['pageId'], $approved['revision']);
    }
}
