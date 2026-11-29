<?php

declare(strict_types=1);

namespace Cms\Publishing\Application;

use Cms\Content\Domain\PageId;
use Cms\Publishing\Domain\PagePublicationHistoryEntry;
use Cms\Publishing\Domain\PublishedPageRepository;

final readonly class ListPagePublicationHistory
{
    public function __construct(private PublishedPageRepository $pages)
    {
    }

    /** @return array{items: list<array{snapshotId: string, sourceRevision: int, title: string, locale: string, url: string, publishedAt: string, active: bool}>, hasMore: bool} */
    public function __invoke(PageId $pageId, int $limit, int $offset): array
    {
        $history = $this->pages->history($pageId->value, $limit + 1, $offset);

        return [
            'items' => array_map(static fn (PagePublicationHistoryEntry $entry): array => [
                'snapshotId' => $entry->snapshotId,
                'sourceRevision' => $entry->sourceRevision,
                'title' => $entry->title,
                'locale' => $entry->locale,
                'url' => '/' . $entry->publicPath,
                'publishedAt' => $entry->publishedAt->format(DATE_ATOM),
                'active' => $entry->active,
            ], array_slice($history, 0, $limit)),
            'hasMore' => count($history) > $limit,
        ];
    }
}
