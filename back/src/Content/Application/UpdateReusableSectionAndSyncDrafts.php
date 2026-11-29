<?php

declare(strict_types=1);

namespace Cms\Content\Application;

use Cms\Content\Domain\PageId;
use Psr\Log\LoggerInterface;

/** @phpstan-import-type RefreshResult from RefreshSectionPlacements */
final readonly class UpdateReusableSectionAndSyncDrafts
{
    private const LIMIT = 50;

    public function __construct(
        private ManageReusableSections $sections,
        private PageSectionUsageLookup $usage,
        private RefreshSectionPlacements $refresh,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param list<array<string, mixed>> $blocks
     * @return array{id: string, name: string, blocks: list<array{id: string, type: string, data: array<string, string>}>, version: int, createdAt: string, updatedAt: string, locale: ?string, translationGroupId: string, autoSyncLinkedDrafts?: true, draftSync?: array{items: list<RefreshResult>, hasMore: bool, interrupted?: bool}}
     */
    public function __invoke(
        string $id,
        string $name,
        array $blocks,
        int $expectedVersion,
        ?bool $autoSyncLinkedDrafts,
        bool $forceSync,
        ?PageId $excludePage,
    ): array {
        $section = $this->sections->update($id, $name, $blocks, $expectedVersion, $autoSyncLinkedDrafts);
        if (!$forceSync && !($section['autoSyncLinkedDrafts'] ?? false)) {
            return $section;
        }

        $items = [];
        $hasMore = false;

        try {
            $lookahead = self::LIMIT + 1 + ($excludePage === null ? 0 : 1);
            $usage = $this->usage->forSection($id, $lookahead, 0);
            $targets = [];
            foreach ($usage['items'] as $item) {
                if ($item['pageId'] !== $excludePage?->value) {
                    $targets[] = ['pageId' => PageId::fromString($item['pageId']), 'version' => $item['version']];
                }
            }
            $hasMore = count($targets) > self::LIMIT;
            if ($targets !== []) {
                $items = ($this->refresh)($id, $section['version'], array_slice($targets, 0, self::LIMIT));
            }
            $interrupted = $this->sections->get($id)['version'] !== $section['version'];
        } catch (\Throwable $exception) {
            $this->logger->error('Synchronization of linked drafts was interrupted after saving a reusable section.', [
                'sectionId' => $id,
                'sectionVersion' => $section['version'],
                'exception' => $exception::class,
            ]);
            $interrupted = true;
        }

        return [
            ...$section,
            'draftSync' => [
                'items' => $items,
                'hasMore' => $hasMore,
                ...($interrupted ? ['interrupted' => true] : []),
            ],
        ];
    }
}
