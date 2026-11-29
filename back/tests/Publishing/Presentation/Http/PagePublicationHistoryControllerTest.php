<?php

declare(strict_types=1);

namespace Cms\Tests\Publishing\Presentation\Http;

use Cms\Content\Application\CreatePage\CreatePage;
use Cms\Content\Domain\PageId;
use Cms\Publishing\Application\ListPagePublicationHistory;
use Cms\Publishing\Application\PublishPage\PublishPage;
use Cms\Publishing\Domain\PublishedPageRepository;
use Cms\Publishing\Infrastructure\Persistence\DoctrinePublishedPageRepository;
use Cms\Publishing\Presentation\Http\PagePublicationHistoryController;
use Cms\Tests\Content\InMemoryPageRepository;
use Cms\Tests\Publishing\InMemoryPublishedPageRepository;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class PagePublicationHistoryControllerTest extends TestCase
{
    #[RequiresPhpExtension('pdo_sqlite')]
    public function testSnapshotsAreScopedToThePageAndActiveFirstBeforePaging(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement(<<<'SQL'
CREATE TABLE published_page_snapshots (
    id TEXT PRIMARY KEY, page_id TEXT NOT NULL, source_revision INTEGER NOT NULL,
    title TEXT NOT NULL, locale TEXT NOT NULL, public_path TEXT NOT NULL, published_at TEXT NOT NULL
)
SQL);
        $connection->executeStatement('CREATE TABLE published_page_routes (page_id TEXT PRIMARY KEY, snapshot_id TEXT UNIQUE)');
        $connection->executeStatement('CREATE TABLE published_page_redirects (source_slug TEXT PRIMARY KEY, page_id TEXT NOT NULL)');

        $pageId = self::id(100);
        foreach ([
            [3, $pageId, 3, 'Later title', 'en', 'later', '11:00:00'],
            [1, $pageId, 1, 'Earlier title', 'ru-RU', 'ru-RU/earlier', '10:00:00'],
            [2, $pageId, 2, 'Changed title', 'ru-RU', 'ru-RU/changed', '11:00:00'],
            [4, self::id(101), 1, 'Unrelated page', 'en', 'other', '12:00:00'],
        ] as [$snapshot, $page, $revision, $title, $locale, $path, $time]) {
            $connection->insert('published_page_snapshots', [
                'id' => self::id($snapshot),
                'page_id' => $page,
                'source_revision' => $revision,
                'title' => $title,
                'locale' => $locale,
                'public_path' => $path,
                'published_at' => '2026-11-29 ' . $time . '.000000',
            ]);
        }
        $connection->insert('published_page_routes', ['page_id' => $pageId, 'snapshot_id' => self::id(1)]);
        $connection->insert('published_page_routes', ['page_id' => self::id(101), 'snapshot_id' => self::id(4)]);

        $repository = new DoctrinePublishedPageRepository($connection);
        $controller = new PagePublicationHistoryController(new ListPagePublicationHistory($repository));
        $route = '/api/v1/admin/pages/' . $pageId . '/publication-history';
        $first = self::decode($controller($pageId, Request::create($route . '?limit=1')));
        self::assertTrue($first['hasMore']);
        self::assertSame([[
            'snapshotId' => self::id(1),
            'sourceRevision' => 1,
            'title' => 'Earlier title',
            'locale' => 'ru-RU',
            'url' => '/ru-RU/earlier',
            'publishedAt' => '2026-11-29T10:00:00+00:00',
            'active' => true,
        ]], $first['items']);

        $remaining = self::decode($controller($pageId, Request::create($route . '?limit=2&offset=1')));
        self::assertFalse($remaining['hasMore']);
        self::assertSame([self::id(2), self::id(3)], array_column($remaining['items'], 'snapshotId'));
        self::assertSame([false, false], array_column($remaining['items'], 'active'));

        $repository->unpublish($pageId);
        $unpublished = self::decode($controller($pageId, Request::create($route)));
        self::assertSame([self::id(2), self::id(3), self::id(1)], array_column($unpublished['items'], 'snapshotId'));
        self::assertSame([false, false, false], array_column($unpublished['items'], 'active'));
    }

    public function testRepublishingTheSameRevisionKeepsOneHistoryItem(): void
    {
        $drafts = new InMemoryPageRepository();
        $live = new InMemoryPublishedPageRepository();
        $publish = new PublishPage($drafts, $live);
        $page = (new CreatePage($drafts))('Landing page', 'landing');
        $first = $publish($page->id, 1);
        $replayed = $publish($page->id, 1);
        self::assertSame($first->snapshotId, $replayed->snapshotId);

        $controller = new PagePublicationHistoryController(new ListPagePublicationHistory($live));
        $history = self::decode($controller($page->id, Request::create('/api/v1/admin/pages/' . $page->id . '/publication-history')));
        self::assertFalse($history['hasMore']);
        self::assertSame([$first->snapshotId], array_column($history['items'], 'snapshotId'));
    }

    public function testUnknownPageReturnsEmptyWithDefaultPaginationAndInvalidInputsReturn422(): void
    {
        $pageId = PageId::new()->value;
        $repository = $this->createMock(PublishedPageRepository::class);
        $repository->expects(self::once())->method('history')->with($pageId, 26, 0)->willReturn([]);
        $controller = new PagePublicationHistoryController(new ListPagePublicationHistory($repository));
        $route = '/api/v1/admin/pages/' . $pageId . '/publication-history';
        self::assertSame(['items' => [], 'hasMore' => false], self::decode($controller($pageId, Request::create($route))));
        self::assertSame(422, $controller('invalid-id', Request::create($route))->getStatusCode());
        foreach (['limit=0', 'limit=101', 'limit%5B%5D=25', 'offset=-1', 'offset=1.5', 'offset%5B%5D=0', 'status=active'] as $query) {
            self::assertSame(422, $controller($pageId, Request::create($route . '?' . $query))->getStatusCode(), $query);
        }
    }

    private static function id(int $suffix): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', $suffix);
    }

    /** @return array{items: list<array<string, mixed>>, hasMore: bool} */
    private static function decode(JsonResponse $response): array
    {
        self::assertSame(200, $response->getStatusCode());

        /** @var array{items: list<array<string, mixed>>, hasMore: bool} $body */
        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return $body;
    }
}
