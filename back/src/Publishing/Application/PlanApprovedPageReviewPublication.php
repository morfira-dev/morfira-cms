<?php

declare(strict_types=1);

namespace Cms\Publishing\Application;

use Cms\Content\Application\ManagePageReviews;
use Cms\Content\Domain\PageId;
use Cms\Publishing\Domain\PublicationSchedule;
use Cms\Publishing\Domain\PublicationScheduleRepository;
use Cms\Publishing\Domain\PublicationTarget;

final readonly class PlanApprovedPageReviewPublication
{
    public function __construct(private ManagePageReviews $reviews, private PublicationScheduleRepository $schedules)
    {
    }

    public function __invoke(string $reviewId, \DateTimeImmutable $scheduledAt): PublicationScheduleView
    {
        $approved = $this->reviews->approvedRevision($reviewId);
        $pageId = $approved['pageId']->value;
        $sourceVersion = $approved['revision']->revision;
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        $current = $this->schedules->find(PublicationTarget::Page, $pageId);
        $schedule = $current === null
            ? PublicationSchedule::plan(PageId::new()->value, PublicationTarget::Page, $pageId, $sourceVersion, $scheduledAt, $now, $reviewId)
            : $current->reschedule($sourceVersion, $scheduledAt, $now, $reviewId);
        $this->schedules->save($schedule);

        return PublicationScheduleView::fromSchedule($schedule);
    }
}
