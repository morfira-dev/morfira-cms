<?php

declare(strict_types=1);

namespace Cms\Tests\Publishing\Presentation\Http;

use Cms\Publishing\Application\ListPagePublicationSchedules;
use Cms\Publishing\Domain\PublicationScheduleRepository;
use Cms\Publishing\Domain\PublicationTarget;
use Cms\Publishing\Infrastructure\Persistence\DoctrinePublicationScheduleRepository;
use Cms\Publishing\Presentation\Http\PagePublicationSchedulesController;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class PagePublicationSchedulesControllerTest extends TestCase
{
    #[RequiresPhpExtension('pdo_sqlite')]
    public function testTargetAndStatusFiltersApplyBeforeStablePagination(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement(<<<'SQL'
CREATE TABLE publishing_schedules (
    id TEXT PRIMARY KEY, target_type TEXT NOT NULL, target_id TEXT NOT NULL,
    source_version INTEGER NOT NULL, scheduled_at TEXT NOT NULL, status TEXT NOT NULL,
    failure_reason TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL, page_review_id TEXT
)
SQL);
        $reviewId = self::id(500);
        foreach ([
            [8, 'page', 'pending', '12:00'],
            [7, 'page', 'pending', '11:00'],
            [4, 'page', 'failed', '09:00'],
            [3, 'entry', 'pending', '09:00'],
            [9, 'page', 'pending', '10:00'],
            [2, 'page', 'pending', '10:00'],
            [1, 'page', 'completed', '11:30'],
        ] as [$id, $target, $status, $time]) {
            $connection->insert('publishing_schedules', [
                'id' => self::id($id),
                'target_type' => $target,
                'target_id' => self::id($id + 100),
                'source_version' => 2,
                'scheduled_at' => sprintf('2026-11-29 %s:00.000000', $time),
                'status' => $status,
                'failure_reason' => $status === 'failed' ? 'Revision is unavailable.' : null,
                'created_at' => '2026-11-29 00:00:00.000000',
                'updated_at' => '2026-11-29 00:00:00.000000',
                'page_review_id' => $id === 9 ? $reviewId : null,
            ]);
        }
        $controller = new PagePublicationSchedulesController(
            new ListPagePublicationSchedules(new DoctrinePublicationScheduleRepository($connection)),
        );
        $response = $controller(Request::create('/api/v1/admin/page-publication-schedules?status=pending&limit=2&offset=1'));
        self::assertSame(200, $response->getStatusCode());
        $payload = self::decode($response);
        self::assertSame([self::id(9), self::id(7)], array_column($payload['items'], 'id'));
        self::assertTrue($payload['hasMore']);
        self::assertSame($reviewId, $payload['items'][0]['pageReviewId']);
        self::assertArrayNotHasKey('pageReviewId', $payload['items'][1]);

        $last = self::decode($controller(Request::create('/api/v1/admin/page-publication-schedules?status=pending&limit=1&offset=3')));
        self::assertSame([self::id(8)], array_column($last['items'], 'id'));
        self::assertFalse($last['hasMore']);

        $all = self::decode($controller(Request::create('/api/v1/admin/page-publication-schedules')));
        self::assertSame(array_map(self::id(...), [4, 2, 9, 7, 1, 8]), array_column($all['items'], 'id'));
        self::assertSame('Revision is unavailable.', $all['items'][0]['failureReason']);
        self::assertFalse($all['hasMore']);
    }

    public function testDefaultPaginationFetchesOneExtraRowAndRejectsInvalidQueries(): void
    {
        $repository = $this->createMock(PublicationScheduleRepository::class);
        $repository->expects(self::once())->method('list')->with(PublicationTarget::Page, null, 26, 0)->willReturn([]);
        $controller = new PagePublicationSchedulesController(new ListPagePublicationSchedules($repository));
        $response = $controller(Request::create('/api/v1/admin/page-publication-schedules'));
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['items' => [], 'hasMore' => false], self::decode($response));

        foreach ([
            'limit=0', 'limit=101', 'limit=2.5', 'limit%5B%5D=25', 'offset=-1', 'offset%5B%5D=0',
            'offset=9999999999999999999999999', 'status=', 'status=unknown', 'status%5B%5D=pending', 'targetType=entry',
        ] as $query) {
            $response = $controller(Request::create('/api/v1/admin/page-publication-schedules?' . $query));
            self::assertSame(422, $response->getStatusCode(), $query);
        }
    }

    private static function id(int $suffix): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', $suffix);
    }

    /** @return array{items: list<array<string, mixed>>, hasMore: bool} */
    private static function decode(JsonResponse $response): array
    {
        /** @var array{items: list<array<string, mixed>>, hasMore: bool} $body */
        $body = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);

        return $body;
    }
}
