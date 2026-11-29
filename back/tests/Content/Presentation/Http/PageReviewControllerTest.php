<?php

declare(strict_types=1);

namespace Cms\Tests\Content\Presentation\Http;

use Cms\Content\Application\CreatePage\CreatePage;
use Cms\Content\Application\GetPage\GetPage;
use Cms\Content\Application\ManagePageReviews;
use Cms\Content\Application\UpdatePage\UpdatePage;
use Cms\Content\Domain\PageId;
use Cms\Content\Domain\PageReview;
use Cms\Content\Domain\PageReviewStatus;
use Cms\Content\Domain\PageSeo;
use Cms\Content\Infrastructure\Persistence\DoctrinePageReviewRepository;
use Cms\Content\Infrastructure\Twig\RichTextExtension;
use Cms\Content\Presentation\Http\PagePreviewController;
use Cms\Content\Presentation\Http\PageReviewController;
use Cms\Identity\Infrastructure\Security\SecurityUser;
use Cms\Publishing\Application\PlanApprovedPageReviewPublication;
use Cms\Publishing\Application\PublishApprovedPageReview;
use Cms\Publishing\Application\PublishPage\PublishPage;
use Cms\Publishing\Domain\PublicationTarget;
use Cms\Publishing\Presentation\Http\PublishApprovedPageReviewController;
use Cms\Publishing\Presentation\Http\ScheduleApprovedPageReviewController;
use Cms\Tests\Content\InMemoryPageRepository;
use Cms\Tests\Content\PassThroughRichTextSanitizer;
use Cms\Tests\Publishing\InMemoryPublicationScheduleRepository;
use Cms\Tests\Publishing\InMemoryPublishedPageRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

#[RequiresPhpExtension('pdo_sqlite')]
final class PageReviewControllerTest extends TestCase
{
    private const EDITOR_ID = '33333333-3333-4333-8333-333333333333';
    private const OWNER_ID = '44444444-4444-4444-8444-444444444444';

    private Connection $connection;
    private DoctrinePageReviewRepository $repository;
    private InMemoryPageRepository $pages;
    private PageId $pageId;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('PRAGMA foreign_keys = ON');
        $this->connection->executeStatement('CREATE TABLE content_page_revisions (page_id TEXT NOT NULL, revision_number INT NOT NULL, PRIMARY KEY (page_id, revision_number))');
        $this->connection->executeStatement(<<<'SQL'
CREATE TABLE content_page_reviews (
    id TEXT PRIMARY KEY,
    page_id TEXT NOT NULL,
    revision_number INT NOT NULL,
    page_title TEXT NOT NULL,
    page_slug TEXT NOT NULL,
    locale TEXT NOT NULL,
    status TEXT NOT NULL,
    submitted_by TEXT NOT NULL,
    submitted_at TEXT NOT NULL,
    decided_by TEXT,
    decided_at TEXT,
    comment TEXT,
    UNIQUE (page_id, revision_number),
    FOREIGN KEY (page_id, revision_number) REFERENCES content_page_revisions (page_id, revision_number) ON DELETE CASCADE
)
SQL);
        $this->repository = new DoctrinePageReviewRepository($this->connection);
        $this->pages = new InMemoryPageRepository();
        $created = (new CreatePage($this->pages))('Original title', 'original', 'pt-BR');
        $this->pageId = PageId::fromString($created->id);
        (new UpdatePage($this->pages, new PassThroughRichTextSanitizer()))(
            $created->id,
            'New title',
            'new-title',
            [['id' => PageId::new()->value, 'type' => 'hero', 'data' => ['heading' => 'Reviewed heading']]],
            PageSeo::defaults(),
            1,
        );
        $this->connection->insert('content_page_revisions', ['page_id' => $created->id, 'revision_number' => 1]);
        $this->connection->insert('content_page_revisions', ['page_id' => $created->id, 'revision_number' => 2]);
    }

    public function test_review_is_bound_to_the_submitted_revision_and_idempotent(): void
    {
        $editor = $this->controller(owner: false);
        $submitted = $editor->submit($this->pageId->value, self::request(['revision' => 1]));
        self::assertSame(201, $submitted->getStatusCode());
        $review = self::body($submitted);
        self::assertSame('Original title', $review['pageTitle']);
        self::assertSame('original', $review['pageSlug']);
        self::assertSame('pt-BR', $review['locale']);
        self::assertSame(1, $review['revision']);
        self::assertSame('pending', $review['status']);
        self::assertSame(self::EDITOR_ID, $review['submittedBy']);

        $retry = $this->controller(owner: true)->submit($this->pageId->value, self::request(['revision' => 1]));
        self::assertSame(200, $retry->getStatusCode());
        self::assertSame($review, self::body($retry));
        self::assertSame(404, $editor->submit($this->pageId->value, self::request(['revision' => 3]))->getStatusCode());
        self::assertSame(422, $editor->submit($this->pageId->value, self::request(['revision' => 1, 'actor' => self::OWNER_ID]))->getStatusCode());

        $listed = $editor->list(Request::create('/?status=pending&pageId=' . $this->pageId->value . '&limit=1'));
        self::assertSame([$review], self::body($listed)['items']);
        self::assertSame([], self::body($editor->list(Request::create('/?status=approved')))['items']);
        self::assertSame(422, $editor->list(Request::create('/?limit=101'))->getStatusCode());

        $newRevisionReview = $editor->submit($this->pageId->value, self::request(['revision' => 2]));
        self::assertSame(201, $newRevisionReview->getStatusCode());
        self::assertSame('New title', self::body($newRevisionReview)['pageTitle']);
    }

    public function test_private_review_preview_renders_the_exact_revision_after_draft_changes(): void
    {
        $review = self::body($this->controller(owner: false)->submit($this->pageId->value, self::request(['revision' => 2])));
        self::assertIsString($id = $review['id']);
        (new UpdatePage($this->pages, new PassThroughRichTextSanitizer()))(
            $this->pageId->value, 'Later title', 'later-title', [], PageSeo::defaults(), 2, locale: 'en',
        );
        $preview = $this->previewController();

        $response = $preview->review($id);
        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        $body = $response->getContent();
        self::assertIsString($body);
        self::assertStringContainsString('<html lang="pt-BR">', $body);
        self::assertStringContainsString('Review preview · revision 2', $body);
        self::assertStringContainsString('<h1>Reviewed heading</h1>', $body);
        self::assertStringNotContainsString('Later title', $body);

        $draft = $preview($this->pageId->value)->getContent();
        self::assertIsString($draft);
        self::assertStringContainsString('Draft preview · revision 3', $draft);
        self::assertStringContainsString('Later title', $draft);
        self::assertStringNotContainsString('Reviewed heading', $draft);
    }

    public function test_invalid_unknown_and_deleted_review_previews_are_private_not_found(): void
    {
        $review = self::body($this->controller(owner: false)->submit($this->pageId->value, self::request(['revision' => 1])));
        self::assertIsString($id = $review['id']);
        $this->connection->delete('content_page_revisions', ['page_id' => $this->pageId->value, 'revision_number' => 1]);
        $preview = $this->previewController();

        foreach (['malformed', PageId::new()->value, $id] as $unavailable) {
            $response = $preview->review($unavailable);
            self::assertSame(404, $response->getStatusCode());
            self::assertTrue($response->headers->hasCacheControlDirective('private'));
            self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
            self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        }
    }

    public function test_owner_can_decide_once_and_feedback_is_required_for_changes(): void
    {
        $editor = $this->controller(owner: false);
        $review = self::body($editor->submit($this->pageId->value, self::request(['revision' => 1])));
        $id = $review['id'];
        self::assertIsString($id);

        self::assertSame(403, $editor->decide($id, self::request(['status' => 'approved'], 'PATCH'))->getStatusCode());
        $owner = $this->controller(owner: true);
        self::assertSame(422, $owner->decide($id, self::request(['status' => 'changes_requested', 'comment' => " \u{00a0} "], 'PATCH'))->getStatusCode());
        self::assertSame(422, $owner->decide($id, self::request(['status' => 'approved', 'comment' => str_repeat('é', 1001)], 'PATCH'))->getStatusCode());
        self::assertSame(422, $owner->decide($id, self::request(['status' => 'approved', 'comment' => str_repeat(' ', 1001)], 'PATCH'))->getStatusCode());
        self::assertSame(404, $owner->decide(PageId::new()->value, self::request(['status' => 'approved'], 'PATCH'))->getStatusCode());

        $decided = $owner->decide($id, self::request(['status' => 'changes_requested', 'comment' => '  Please update the heading.  '], 'PATCH'));
        self::assertSame(200, $decided->getStatusCode());
        self::assertSame('changes_requested', self::body($decided)['status']);
        self::assertSame(self::OWNER_ID, self::body($decided)['decidedBy']);
        self::assertSame('Please update the heading.', self::body($decided)['comment']);
        self::assertSame(409, $owner->decide($id, self::request(['status' => 'approved'], 'PATCH'))->getStatusCode());
    }

    public function test_owner_can_publish_only_an_approved_revision_without_replacing_the_newer_draft(): void
    {
        $editor = $this->controller(owner: false);
        $owner = $this->controller(owner: true);
        $review = self::body($editor->submit($this->pageId->value, self::request(['revision' => 2])));
        self::assertIsString($id = $review['id']);

        $delivery = new InMemoryPublishedPageRepository();
        $publishPage = new PublishPage($this->pages, $delivery);
        $publish = $this->publicationController($publishPage, owner: true);
        $editorPublish = $this->publicationController($publishPage, owner: false);
        $request = Request::create('/', 'POST');
        self::assertSame(403, $editorPublish($id, $request)->getStatusCode());
        self::assertSame(409, $publish($id, $request)->getStatusCode());
        self::assertSame(404, $publish(PageId::new()->value, $request)->getStatusCode());
        self::assertSame(404, $publish('not-a-review', $request)->getStatusCode());
        self::assertSame(422, $publish($id, self::request(['revision' => 2]))->getStatusCode());
        self::assertSame([], $delivery->allActive());

        self::assertSame(200, $owner->decide($id, self::request(['status' => 'approved'], 'PATCH'))->getStatusCode());
        $current = (new UpdatePage($this->pages, new PassThroughRichTextSanitizer()))(
            $this->pageId->value, 'Latest title', 'latest-title', [], PageSeo::defaults(), 2, locale: 'en',
        );

        $result = $publish($id, $request);
        self::assertSame(200, $result->getStatusCode());
        $snapshot = self::body($result);
        self::assertSame(2, $snapshot['sourceRevision']);
        self::assertSame('New title', $snapshot['title']);
        self::assertSame('pt-BR', $snapshot['locale']);
        self::assertSame('/pt-BR/new-title', $snapshot['url']);
        self::assertCount(1, $delivery->allActive());
        self::assertSame($snapshot, self::body($publish($id, $request)));
        $storedDraft = $this->pages->get($this->pageId);
        self::assertNotNull($storedDraft);
        self::assertSame($current->version, $storedDraft->version);
        self::assertSame('Latest title', $storedDraft->title->value);

        $newer = $publishPage($this->pageId->value, $current->version);
        self::assertSame(409, $publish($id, $request)->getStatusCode());
        self::assertSame($newer->snapshotId, $delivery->findBySlug('latest-title')?->snapshotId);
    }

    public function test_rejected_review_cannot_be_published(): void
    {
        $editor = $this->controller(owner: false);
        $owner = $this->controller(owner: true);
        $review = self::body($editor->submit($this->pageId->value, self::request(['revision' => 1])));
        self::assertIsString($id = $review['id']);
        $decision = self::request(['status' => 'changes_requested', 'comment' => 'Please update the heading.'], 'PATCH');
        self::assertSame(200, $owner->decide($id, $decision)->getStatusCode());

        $delivery = new InMemoryPublishedPageRepository();
        $publish = $this->publicationController(new PublishPage($this->pages, $delivery), owner: true);
        self::assertSame(409, $publish($id, Request::create('/', 'POST'))->getStatusCode());
        self::assertSame([], $delivery->allActive());
    }

    public function test_owner_can_schedule_an_approved_review_after_the_draft_advances(): void
    {
        $editor = $this->controller(owner: false);
        $owner = $this->controller(owner: true);
        $review = self::body($editor->submit($this->pageId->value, self::request(['revision' => 2])));
        self::assertIsString($id = $review['id']);
        $schedules = new InMemoryPublicationScheduleRepository();
        $schedule = $this->scheduleController($schedules, owner: true);
        $editorSchedule = $this->scheduleController($schedules, owner: false);
        $instant = (new \DateTimeImmutable('+2 hours'))->setTimezone(new \DateTimeZone('Europe/Moscow'));
        $request = self::request(['scheduledAt' => $instant->format(DATE_RFC3339_EXTENDED)], 'PUT');
        self::assertSame(403, $editorSchedule($id, $request)->getStatusCode());
        self::assertSame(404, $schedule('invalid-id', $request)->getStatusCode());
        self::assertSame(404, $schedule(PageId::new()->value, $request)->getStatusCode());
        self::assertSame(409, $schedule($id, $request)->getStatusCode());
        self::assertNull($schedules->find(PublicationTarget::Page, $this->pageId->value));

        self::assertSame(200, $owner->decide($id, self::request(['status' => 'approved'], 'PATCH'))->getStatusCode());
        $draft = (new UpdatePage($this->pages, new PassThroughRichTextSanitizer()))(
            $this->pageId->value, 'Later title', 'later-title', [], PageSeo::defaults(), 2,
        );
        self::assertSame(3, $draft->version);

        $result = $schedule($id, $request);
        self::assertSame(200, $result->getStatusCode());
        $payload = self::body($result);
        self::assertSame($id, $payload['pageReviewId']);
        self::assertSame($this->pageId->value, $payload['targetId']);
        self::assertSame(2, $payload['sourceVersion']);
        self::assertSame($instant->setTimezone(new \DateTimeZone('UTC'))->format(DATE_RFC3339_EXTENDED), $payload['scheduledAt']);
    }

    public function test_review_scheduling_rejects_invalid_json_shape_and_dates(): void
    {
        $owner = $this->controller(owner: true);
        $review = self::body($owner->submit($this->pageId->value, self::request(['revision' => 1])));
        self::assertIsString($id = $review['id']);
        self::assertSame(200, $owner->decide($id, self::request(['status' => 'approved'], 'PATCH'))->getStatusCode());
        $schedules = new InMemoryPublicationScheduleRepository();
        $schedule = $this->scheduleController($schedules, owner: true);
        $future = (new \DateTimeImmutable('+1 hour'))->format(DATE_ATOM);

        foreach ([
            Request::create('/', 'PUT', content: '{'),
            self::request([], 'PUT'),
            self::request(['scheduledAt' => null], 'PUT'),
            self::request(['scheduledAt' => $future, 'sourceVersion' => 2], 'PUT'),
            self::request(['scheduledAt' => '2100-02-29T12:00:00Z'], 'PUT'),
            self::request(['scheduledAt' => '2100-01-01 12:00:00Z'], 'PUT'),
            self::request(['scheduledAt' => '2100-01-01T12:00:00+20:77'], 'PUT'),
            self::request(['scheduledAt' => '2000-01-01T12:00:00Z'], 'PUT'),
        ] as $request) {
            self::assertSame(422, $schedule($id, $request)->getStatusCode());
        }
        self::assertNull($schedules->find(PublicationTarget::Page, $this->pageId->value));
    }

    public function test_repository_unique_key_and_decision_write_handle_concurrent_attempts(): void
    {
        $revision = $this->pages->revision($this->pageId, 1);
        self::assertNotNull($revision);
        $now = new \DateTimeImmutable('2026-11-25T12:00:00Z');
        $first = PageReview::submit($this->pageId, $revision, self::EDITOR_ID, $now);
        $second = PageReview::submit($this->pageId, $revision, self::OWNER_ID, $now);
        self::assertSame($first->id, $this->repository->add($first)->id);
        self::assertSame($first->id, $this->repository->add($second)->id);
        self::assertTrue($this->repository->saveDecision($first->decide(PageReviewStatus::Approved, null, self::OWNER_ID, $now)));
        self::assertFalse($this->repository->saveDecision($first->decide(PageReviewStatus::ChangesRequested, 'Needs changes.', self::OWNER_ID, $now)));
        self::assertSame(PageReviewStatus::Approved, $this->repository->get($first->id)?->status);

        $revisionTwo = $this->pages->revision($this->pageId, 2);
        self::assertNotNull($revisionTwo);
        $newest = $this->repository->add(PageReview::submit($this->pageId, $revisionTwo, self::EDITOR_ID, $now->modify('+1 second')));
        self::assertSame([$newest->id], array_map(
            static fn (PageReview $review): string => $review->id,
            $this->repository->list(null, $this->pageId, 1),
        ));

        $this->connection->delete('content_page_revisions', ['page_id' => $this->pageId->value, 'revision_number' => 1]);
        self::assertNull($this->repository->get($first->id));
        self::assertNotNull($this->repository->get($newest->id));
    }

    private function controller(bool $owner): PageReviewController
    {
        $security = $this->createStub(Security::class);
        $security->method('getUser')->willReturn(new SecurityUser(
            $owner ? self::OWNER_ID : self::EDITOR_ID,
            $owner ? 'owner@example.test' : 'editor@example.test',
            '',
            $owner ? ['ROLE_OWNER', 'ROLE_EDITOR'] : ['ROLE_EDITOR'],
        ));
        $security->method('isGranted')->willReturn($owner);

        return new PageReviewController(new ManagePageReviews($this->repository, $this->pages), $security);
    }

    private function previewController(): PagePreviewController
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 4) . '/templates'), ['strict_variables' => true]);
        $twig->addExtension(new RichTextExtension(new PassThroughRichTextSanitizer()));
        $twig->addFunction(new TwigFunction('media_asset', static fn (string $id): null => null));

        return new PagePreviewController(
            new GetPage($this->pages),
            new ManagePageReviews($this->repository, $this->pages),
            $twig,
        );
    }

    private function publicationController(PublishPage $publish, bool $owner): PublishApprovedPageReviewController
    {
        $security = $this->createMock(Security::class);
        $security->expects(self::atLeastOnce())->method('isGranted')->with('ROLE_OWNER')->willReturn($owner);

        return new PublishApprovedPageReviewController(
            new PublishApprovedPageReview(new ManagePageReviews($this->repository, $this->pages), $publish),
            $security,
        );
    }

    private function scheduleController(InMemoryPublicationScheduleRepository $schedules, bool $owner): ScheduleApprovedPageReviewController
    {
        $security = $this->createMock(Security::class);
        $security->expects(self::atLeastOnce())->method('isGranted')->with('ROLE_OWNER')->willReturn($owner);

        return new ScheduleApprovedPageReviewController(
            new PlanApprovedPageReviewPublication(new ManagePageReviews($this->repository, $this->pages), $schedules),
            $security,
        );
    }

    /** @param array<string, mixed> $payload */
    private static function request(array $payload, string $method = 'POST'): Request
    {
        return Request::create('/', $method, content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function body(JsonResponse $response): array
    {
        $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        /** @var array<string, mixed> $payload */
        return $payload;
    }
}
