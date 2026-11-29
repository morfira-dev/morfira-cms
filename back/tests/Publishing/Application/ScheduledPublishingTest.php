<?php

declare(strict_types=1);

namespace Cms\Tests\Publishing\Application;

use Cms\Content\Application\CreateEntry;
use Cms\Content\Application\CreatePage\CreatePage;
use Cms\Content\Application\ManagePageReviews;
use Cms\Content\Application\SanitizeEntryValues;
use Cms\Content\Application\UpdatePage\UpdatePage;
use Cms\Content\Domain\PageId;
use Cms\Content\Domain\PageReview;
use Cms\Content\Domain\PageReviewNotApproved;
use Cms\Content\Domain\PageReviewRepository;
use Cms\Content\Domain\PageReviewStatus;
use Cms\Content\Domain\PageSeo;
use Cms\Publishing\Application\AddPageRedirect;
use Cms\Publishing\Application\CancelPublicationSchedule;
use Cms\Publishing\Application\GetPublicationSchedule;
use Cms\Publishing\Application\GetPublishedPage\GetPublishedPage;
use Cms\Publishing\Application\GetPublishedRedirect\GetPublishedRedirect;
use Cms\Publishing\Application\ListPageRedirects\ListPageRedirects;
use Cms\Publishing\Application\PlanApprovedPageReviewPublication;
use Cms\Publishing\Application\PlanEntryPublication;
use Cms\Publishing\Application\PlanPagePublication;
use Cms\Publishing\Application\PublishApprovedPageReview;
use Cms\Publishing\Application\PublishEntry;
use Cms\Publishing\Application\PublishPage\PublishPage;
use Cms\Publishing\Application\RemovePageRedirect;
use Cms\Publishing\Application\RequirePagePublicationApproval;
use Cms\Publishing\Application\RunScheduledPublications;
use Cms\Publishing\Domain\PublicationScheduleStatus;
use Cms\Publishing\Domain\PublicationSchedule;
use Cms\Publishing\Domain\PublicationTarget;
use Cms\Publishing\Presentation\Http\PublicationScheduleController;
use Cms\Publishing\Presentation\Http\PublishingApiController;
use Cms\Schema\Application\CreateContentType;
use Cms\Schema\Application\GetContentTypeDefinition;
use Cms\Schema\Application\ValidateEntryValues;
use Cms\Settings\Application\GetSiteSettings;
use Cms\Settings\Application\UpdateSiteSettings;
use Cms\Tests\Content\InMemoryEntryRepository;
use Cms\Tests\Content\InMemoryPageRepository;
use Cms\Tests\Content\PassThroughRichTextSanitizer;
use Cms\Tests\Publishing\InMemoryPublicationScheduleRepository;
use Cms\Tests\Publishing\InMemoryPublishedEntryRepository;
use Cms\Tests\Publishing\InMemoryPublishedPageRepository;
use Cms\Tests\Schema\InMemoryContentTypeRepository;
use Cms\Tests\Settings\InMemorySiteSettingsRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ScheduledPublishingTest extends TestCase
{
    #[Test]
    public function it_plans_and_processes_due_pages_and_entries(): void
    {
        [$pages, $entries, $schedules, $publishPage, $publishEntry, $pageId, $entryId] = $this->fixture();
        $due = new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC'));
        (new PlanPagePublication($pages, $schedules))($pageId, 1, $due);
        (new PlanEntryPublication($entries, $schedules))($entryId, 1, $due);
        $this->makeDue($schedules, PublicationTarget::Page, $pageId);
        $this->makeDue($schedules, PublicationTarget::Entry, $entryId);

        $result = ($this->worker($schedules, $publishPage, $publishEntry, $pages))(100);

        self::assertSame(['processed' => 2, 'completed' => 2, 'failed' => 0], $result);
        self::assertSame(PublicationScheduleStatus::Completed, $schedules->find(PublicationTarget::Page, $pageId)?->status);
        self::assertSame(PublicationScheduleStatus::Completed, $schedules->find(PublicationTarget::Entry, $entryId)?->status);
    }

    #[Test]
    public function it_fails_instead_of_publishing_a_newer_page_revision(): void
    {
        [$pages, , $schedules, $publishPage, $publishEntry, $pageId] = $this->fixture();
        $due = new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC'));
        (new PlanPagePublication($pages, $schedules))($pageId, 1, $due);
        $this->makeDue($schedules, PublicationTarget::Page, $pageId);
        (new UpdatePage($pages, new PassThroughRichTextSanitizer()))($pageId, 'Changed', 'landing', [], PageSeo::defaults(), 1);

        $result = ($this->worker($schedules, $publishPage, $publishEntry, $pages))(100);

        self::assertSame(1, $result['failed']);
        self::assertSame(PublicationScheduleStatus::Failed, $schedules->find(PublicationTarget::Page, $pageId)?->status);
    }

    #[Test]
    public function cancellation_prevents_processing(): void
    {
        [$pages, , $schedules, $publishPage, $publishEntry, $pageId] = $this->fixture();
        (new PlanPagePublication($pages, $schedules))($pageId, 1, new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC')));
        $this->makeDue($schedules, PublicationTarget::Page, $pageId);
        (new CancelPublicationSchedule($schedules))(PublicationTarget::Page, $pageId);

        $result = ($this->worker($schedules, $publishPage, $publishEntry, $pages))(100);

        self::assertSame(0, $result['processed']);
        self::assertSame(PublicationScheduleStatus::Cancelled, $schedules->find(PublicationTarget::Page, $pageId)?->status);
    }

    #[Test]
    public function direct_publish_and_schedule_require_approval_of_the_exact_revision(): void
    {
        [$pages, $entries, $schedules, , , $pageId] = $this->fixture();
        $id = PageId::fromString($pageId);
        $revision = $pages->revision($id, 1);
        self::assertNotNull($revision);
        $settings = new InMemorySiteSettingsRepository();
        (new UpdateSiteSettings($settings))('Morfira CMS', 'en', 'UTC', 1, requirePageApproval: true);
        $readSettings = new GetSiteSettings($settings);
        $reviews = $this->createStub(PageReviewRepository::class);
        $now = new \DateTimeImmutable();
        $review = PageReview::submit($id, $revision, PageId::new()->value, $now);
        $reviews->method('forRevision')->willReturnCallback(
            static function (PageId $id, int $revision) use (&$review): ?PageReview {
                return $review->pageId->value === $id->value && $review->revision === $revision ? $review : null;
            },
        );
        $approval = new RequirePagePublicationApproval($readSettings, new ManagePageReviews($reviews, $pages));
        $delivery = new InMemoryPublishedPageRepository();
        $publishing = new PublishingApiController(
            new PublishPage($pages, $delivery, siteSettings: $readSettings, requireApproval: $approval),
            new GetPublishedPage($delivery),
            new GetPublishedRedirect($delivery),
            new ListPageRedirects($delivery),
            new AddPageRedirect($pages, $delivery),
            new RemovePageRedirect($pages, $delivery),
        );
        $scheduling = new PublicationScheduleController(
            new PlanPagePublication($pages, $schedules, $approval),
            new PlanEntryPublication($entries, $schedules),
            new GetPublicationSchedule($schedules),
            new CancelPublicationSchedule($schedules),
        );
        $publish = static fn (int $version) => $publishing->publish(
            $pageId,
            Request::create('/', 'POST', content: json_encode(['version' => $version], JSON_THROW_ON_ERROR)),
        );
        $schedule = static fn (int $version) => $scheduling->putPage(
            $pageId,
            Request::create('/', 'PUT', content: json_encode([
                'sourceVersion' => $version,
                'scheduledAt' => $now->modify('+1 hour')->format(DATE_RFC3339),
            ], JSON_THROW_ON_ERROR)),
        );

        foreach ([$publish(1), $schedule(1)] as $response) {
            self::assertSame(409, $response->getStatusCode());
            self::assertStringContainsString('"code":"page_approval_required"', (string) $response->getContent());
        }
        $review = $review->decide(PageReviewStatus::Approved, null, PageId::new()->value, $now);
        self::assertSame(200, $publish(1)->getStatusCode());
        self::assertSame(200, $schedule(1)->getStatusCode());

        (new UpdatePage($pages, new PassThroughRichTextSanitizer()))($pageId, 'Changed', 'landing', [], PageSeo::defaults(), 1);
        self::assertSame(409, $publish(2)->getStatusCode());
        self::assertSame(409, $schedule(2)->getStatusCode());
        self::assertSame(1, $delivery->findBySlug('landing')?->sourceRevision);
        self::assertSame(1, $schedules->find(PublicationTarget::Page, $pageId)?->sourceVersion);
    }

    #[Test]
    public function enabling_approval_rechecks_already_planned_page_publications_at_execution(): void
    {
        [$pages, $entries, $schedules, , $publishEntry, $pageId, $entryId] = $this->fixture();
        $settings = new InMemorySiteSettingsRepository();
        $readSettings = new GetSiteSettings($settings);
        $reviews = $this->createStub(PageReviewRepository::class);
        $approval = new RequirePagePublicationApproval($readSettings, new ManagePageReviews($reviews, $pages));
        $delivery = new InMemoryPublishedPageRepository();
        $publishPage = new PublishPage($pages, $delivery, siteSettings: $readSettings, requireApproval: $approval);
        $due = new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC'));
        (new PlanPagePublication($pages, $schedules, $approval))($pageId, 1, $due);
        (new PlanEntryPublication($entries, $schedules))($entryId, 1, $due);
        $this->makeDue($schedules, PublicationTarget::Page, $pageId);
        $this->makeDue($schedules, PublicationTarget::Entry, $entryId);
        (new UpdateSiteSettings($settings))('Morfira CMS', 'en', 'UTC', 1, requirePageApproval: true);

        $result = ($this->worker($schedules, $publishPage, $publishEntry, $pages))(100);

        self::assertSame(['processed' => 2, 'completed' => 1, 'failed' => 1], $result);
        self::assertSame(
            'This page revision requires approval before publication.',
            $schedules->find(PublicationTarget::Page, $pageId)?->failureReason,
        );
        self::assertSame(PublicationScheduleStatus::Completed, $schedules->find(PublicationTarget::Entry, $entryId)?->status);
        self::assertNull($delivery->findBySlug('landing'));
    }

    #[Test]
    public function it_publishes_the_scheduled_approved_revision_after_later_edits(): void
    {
        [$pages, , $schedules, , $publishEntry, $pageId] = $this->fixture();
        $review = $this->review($pages, $pageId);
        $reviews = $this->reviewUseCase($pages, $review);
        $due = new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC'));
        $planned = (new PlanApprovedPageReviewPublication($reviews, $schedules))($review->id, $due);
        self::assertSame(1, $planned->sourceVersion);
        self::assertSame($review->id, $planned->toArray()['pageReviewId']);

        (new UpdatePage($pages, new PassThroughRichTextSanitizer()))($pageId, 'Changed', 'changed', [], PageSeo::defaults(), 1);
        $this->makeDue($schedules, PublicationTarget::Page, $pageId);
        $delivery = new InMemoryPublishedPageRepository();
        $worker = $this->worker($schedules, new PublishPage($pages, $delivery), $publishEntry, $pages, $reviews);

        self::assertSame(['processed' => 1, 'completed' => 1, 'failed' => 0], $worker(100));
        self::assertSame(1, $delivery->findBySlug('landing')?->sourceRevision);
        self::assertNull($delivery->findBySlug('changed'));
        self::assertSame(2, $pages->get(PageId::fromString($pageId))?->version);
        $completed = $schedules->find(PublicationTarget::Page, $pageId);
        self::assertNotNull($completed);
        self::assertSame(PublicationScheduleStatus::Completed, $completed->status);
        self::assertSame($review->id, $completed->pageReviewId);
        self::assertSame(['processed' => 0, 'completed' => 0, 'failed' => 0], $worker(100));
    }

    #[Test]
    public function a_pending_review_cannot_be_scheduled_as_approved(): void
    {
        [$pages, , $schedules, , , $pageId] = $this->fixture();
        $review = $this->review($pages, $pageId, approved: false);
        $plan = new PlanApprovedPageReviewPublication($this->reviewUseCase($pages, $review), $schedules);

        $this->expectException(PageReviewNotApproved::class);
        $plan($review->id, new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC')));
    }

    #[Test]
    public function it_preserves_a_newer_active_snapshot_when_an_older_approved_schedule_fires(): void
    {
        [$pages, , $schedules, , $publishEntry, $pageId] = $this->fixture();
        $review = $this->review($pages, $pageId);
        $reviews = $this->reviewUseCase($pages, $review);
        (new PlanApprovedPageReviewPublication($reviews, $schedules))($review->id, new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC')));
        $this->makeDue($schedules, PublicationTarget::Page, $pageId);
        (new UpdatePage($pages, new PassThroughRichTextSanitizer()))($pageId, 'Changed', 'landing', [], PageSeo::defaults(), 1);
        $delivery = new InMemoryPublishedPageRepository();
        $publishPage = new PublishPage($pages, $delivery);
        $newer = $publishPage($pageId, 2);

        self::assertSame(['processed' => 1, 'completed' => 0, 'failed' => 1], ($this->worker($schedules, $publishPage, $publishEntry, $pages, $reviews))(100));
        self::assertSame($newer->snapshotId, $delivery->findBySlug('landing')?->snapshotId);
        self::assertSame('A newer revision of this page is already published.', $schedules->find(PublicationTarget::Page, $pageId)?->failureReason);
    }

    #[Test]
    public function missing_or_mismatched_reviews_never_fall_back_to_direct_publication(): void
    {
        [$pages, , $schedules, , $publishEntry, $pageId] = $this->fixture();
        $review = $this->review($pages, $pageId);
        $reviews = $this->reviewUseCase($pages, $review);
        (new UpdatePage($pages, new PassThroughRichTextSanitizer()))($pageId, 'Changed', 'landing', [], PageSeo::defaults(), 1);
        $delivery = new InMemoryPublishedPageRepository();
        $worker = $this->worker($schedules, new PublishPage($pages, $delivery), $publishEntry, $pages, $reviews);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        foreach ([
            [PageId::new()->value, 'Page review not found.'],
            [$review->id, 'The page review no longer matches the scheduled page revision.'],
        ] as [$reviewId, $expected]) {
            $schedules->save(PublicationSchedule::plan(
                PageId::new()->value,
                PublicationTarget::Page,
                $pageId,
                2,
                $now->modify('-1 second'),
                $now->modify('-2 seconds'),
                $reviewId,
            ));
            self::assertSame(['processed' => 1, 'completed' => 0, 'failed' => 1], $worker(100));
            self::assertSame($expected, $schedules->find(PublicationTarget::Page, $pageId)?->failureReason);
        }

        self::assertNull($delivery->findBySlug('landing'));
    }

    #[Test]
    public function replacing_and_cancelling_the_page_slot_preserve_the_current_attribution(): void
    {
        [$pages, , $schedules, , , $pageId] = $this->fixture();
        $review = $this->review($pages, $pageId);
        $due = new \DateTimeImmutable('+1 hour', new \DateTimeZone('UTC'));
        $ordinary = (new PlanPagePublication($pages, $schedules))($pageId, 1, $due);
        self::assertArrayNotHasKey('pageReviewId', $ordinary->toArray());

        $reviewed = (new PlanApprovedPageReviewPublication($this->reviewUseCase($pages, $review), $schedules))($review->id, $due);
        self::assertSame($ordinary->id, $reviewed->id);
        self::assertSame($review->id, $reviewed->pageReviewId);

        $cancelled = (new CancelPublicationSchedule($schedules))(PublicationTarget::Page, $pageId);
        self::assertNotNull($cancelled);
        self::assertSame(PublicationScheduleStatus::Cancelled->value, $cancelled->status);
        self::assertSame($review->id, $cancelled->pageReviewId);

        $restoredOrdinary = (new PlanPagePublication($pages, $schedules))($pageId, 1, $due);
        self::assertSame($ordinary->id, $restoredOrdinary->id);
        self::assertArrayNotHasKey('pageReviewId', $restoredOrdinary->toArray());
    }

    /** @return array{InMemoryPageRepository, InMemoryEntryRepository, InMemoryPublicationScheduleRepository, PublishPage, PublishEntry, string, string} */
    private function fixture(): array
    {
        $pages = new InMemoryPageRepository();
        $page = (new CreatePage($pages))('Landing', 'landing');
        $types = new InMemoryContentTypeRepository();
        $type = (new CreateContentType($types))('Article', 'articles', []);
        $definitions = new GetContentTypeDefinition($types);
        $validator = new ValidateEntryValues($definitions);
        $sanitizer = new SanitizeEntryValues($definitions, new PassThroughRichTextSanitizer());
        $entries = new InMemoryEntryRepository();
        $entry = (new CreateEntry($entries, $validator, $sanitizer))($type->id, 'First', 'first', []);
        $schedules = new InMemoryPublicationScheduleRepository();

        return [
            $pages,
            $entries,
            $schedules,
            new PublishPage($pages, new InMemoryPublishedPageRepository()),
            new PublishEntry($entries, new InMemoryPublishedEntryRepository(), $definitions, $validator, $sanitizer),
            $page->id,
            $entry->id,
        ];
    }

    private function makeDue(InMemoryPublicationScheduleRepository $schedules, PublicationTarget $target, string $targetId): void
    {
        $schedule = $schedules->find($target, $targetId);
        self::assertNotNull($schedule);
        $schedules->save(PublicationSchedule::reconstitute(
            $schedule->id,
            $schedule->target,
            $schedule->targetId,
            $schedule->sourceVersion,
            new \DateTimeImmutable('-1 second', new \DateTimeZone('UTC')),
            $schedule->status,
            $schedule->failureReason,
            $schedule->createdAt,
            $schedule->updatedAt,
            $schedule->pageReviewId,
        ));
    }

    private function worker(
        InMemoryPublicationScheduleRepository $schedules,
        PublishPage $publishPage,
        PublishEntry $publishEntry,
        InMemoryPageRepository $pages,
        ?ManagePageReviews $reviews = null,
    ): RunScheduledPublications {
        $reviews ??= new ManagePageReviews($this->createStub(PageReviewRepository::class), $pages);

        return new RunScheduledPublications($schedules, $publishPage, $publishEntry, new PublishApprovedPageReview($reviews, $publishPage));
    }

    private function review(InMemoryPageRepository $pages, string $pageId, bool $approved = true): PageReview
    {
        $id = PageId::fromString($pageId);
        $revision = $pages->revision($id, 1);
        self::assertNotNull($revision);
        $now = new \DateTimeImmutable();
        $review = PageReview::submit($id, $revision, PageId::new()->value, $now);

        return $approved ? $review->decide(PageReviewStatus::Approved, null, PageId::new()->value, $now) : $review;
    }

    private function reviewUseCase(InMemoryPageRepository $pages, PageReview $review): ManagePageReviews
    {
        $repository = $this->createStub(PageReviewRepository::class);
        $repository->method('get')->willReturnCallback(static fn (string $id): ?PageReview => $id === $review->id ? $review : null);

        return new ManagePageReviews($repository, $pages);
    }
}
