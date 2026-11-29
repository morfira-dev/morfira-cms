<?php

declare(strict_types=1);

namespace Cms\Publishing\Infrastructure\Persistence;

use Cms\Publishing\Domain\NewerPageRevisionAlreadyPublished;
use Cms\Publishing\Domain\PagePublicationHistoryEntry;
use Cms\Publishing\Domain\PublishedPage;
use Cms\Publishing\Domain\PublishedPageRepository;
use Cms\Publishing\Domain\PublishedRedirect;
use Cms\Publishing\Domain\PublishedSlugAlreadyExists;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\ParameterType;

final readonly class DoctrinePublishedPageRepository implements PublishedPageRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function publish(PublishedPage $page, bool $rejectOlderThanActive = false): PublishedPage
    {
        $existing = $this->findByRevision($page->pageId, $page->sourceRevision);

        if ($existing !== null) {
            $this->activate($existing, $rejectOlderThanActive);
            return $existing;
        }

        try {
            $this->connection->transactional(function (Connection $connection) use ($page, $rejectOlderThanActive): void {
                $connection->insert('published_page_snapshots', [
                    'id' => $page->snapshotId,
                    'page_id' => $page->pageId,
                    'source_revision' => $page->sourceRevision,
                    'title' => $page->title,
                    'slug' => $page->slug,
                    'blocks' => json_encode($page->blocks, JSON_THROW_ON_ERROR),
                    'seo' => json_encode($page->seo, JSON_THROW_ON_ERROR),
                    'layout' => json_encode($page->resolvedLayout(), JSON_THROW_ON_ERROR),
                    'published_at' => $page->publishedAt->format('Y-m-d H:i:s.u'),
                    'locale' => $page->locale,
                    'translation_group_id' => $page->resolvedTranslationGroupId(),
                    'public_path' => $page->resolvedPublicPath(),
                ]);
                $this->activateUsing($connection, $page, $rejectOlderThanActive);
            });
        } catch (UniqueConstraintViolationException) {
            $existing = $this->findByRevision($page->pageId, $page->sourceRevision);

            if ($existing === null) {
                throw new PublishedSlugAlreadyExists($page->resolvedPublicPath());
            }

            $this->activate($existing, $rejectOlderThanActive);
            return $existing;
        }

        return $page;
    }

    public function unpublish(string $pageId): void
    {
        $this->connection->transactional(function (Connection $connection) use ($pageId): void {
            $connection->delete('published_page_routes', ['page_id' => $pageId]);
            $connection->delete('published_page_redirects', ['page_id' => $pageId]);
        });
    }

    public function findBySlug(string $slug): ?PublishedPage
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
SELECT snapshot.*
FROM published_page_routes route
JOIN published_page_snapshots snapshot ON snapshot.id = route.snapshot_id
WHERE route.slug = ?
SQL, [$slug]);

        return $row === false ? null : $this->hydrate($row);
    }

    public function findRedirectTargetBySlug(string $slug): ?PublishedPage
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
SELECT snapshot.*
FROM published_page_redirects redirect
JOIN published_page_routes route ON route.page_id = redirect.page_id
JOIN published_page_snapshots snapshot ON snapshot.id = route.snapshot_id
WHERE redirect.source_slug = ?
SQL, [$slug]);

        return $row === false ? null : $this->hydrate($row);
    }

    public function history(string $pageId, int $limit, int $offset): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT snapshot.id, snapshot.source_revision, snapshot.title, snapshot.locale, snapshot.public_path, snapshot.published_at,
       CASE WHEN route.snapshot_id IS NULL THEN 0 ELSE 1 END AS is_active
FROM published_page_snapshots snapshot
LEFT JOIN published_page_routes route ON route.page_id = snapshot.page_id AND route.snapshot_id = snapshot.id
WHERE snapshot.page_id = ?
ORDER BY is_active DESC, snapshot.published_at DESC, snapshot.id ASC
LIMIT ? OFFSET ?
SQL, [$pageId, $limit, $offset], [ParameterType::STRING, ParameterType::INTEGER, ParameterType::INTEGER]);

        return array_map(static fn (array $row): PagePublicationHistoryEntry => new PagePublicationHistoryEntry(
            self::stringValue($row, 'id'),
            self::intValue($row, 'source_revision'),
            self::stringValue($row, 'title'),
            self::stringValue($row, 'locale'),
            self::stringValue($row, 'public_path'),
            new \DateTimeImmutable(self::stringValue($row, 'published_at'), new \DateTimeZone('UTC')),
            self::intValue($row, 'is_active') === 1,
        ), $rows);
    }

    public function redirectsForPage(string $pageId): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT redirect.source_slug, route.slug AS target_slug
FROM published_page_redirects redirect
JOIN published_page_routes route ON route.page_id = redirect.page_id
WHERE redirect.page_id = ?
ORDER BY redirect.created_at DESC, redirect.source_slug ASC
SQL, [$pageId]);

        return array_map(
            static fn (array $row): PublishedRedirect => new PublishedRedirect(
                self::stringValue($row, 'source_slug'),
                self::stringValue($row, 'target_slug'),
            ),
            $rows,
        );
    }

    public function addRedirect(string $pageId, string $sourceSlug): PublishedRedirect
    {
        try {
            return $this->connection->transactional(function (Connection $connection) use ($pageId, $sourceSlug): PublishedRedirect {
                $targetSlug = $connection->fetchOne('SELECT slug FROM published_page_routes WHERE page_id = ? FOR UPDATE', [$pageId]);
                if (!is_string($targetSlug)) throw new \Cms\Publishing\Domain\PublishedPageNotActive();
                $redirect = new PublishedRedirect($sourceSlug, $targetSlug);
                $activeOwner = $connection->fetchOne('SELECT page_id FROM published_page_routes WHERE slug = ? FOR UPDATE', [$sourceSlug]);
                if (is_string($activeOwner)) throw new PublishedSlugAlreadyExists($sourceSlug);
                $redirectOwner = $connection->fetchOne('SELECT page_id FROM published_page_redirects WHERE source_slug = ? FOR UPDATE', [$sourceSlug]);
                if (is_string($redirectOwner) && $redirectOwner !== $pageId) throw new PublishedSlugAlreadyExists($sourceSlug);
                if (!is_string($redirectOwner)) {
                    $connection->insert('published_page_redirects', ['source_slug'=>$sourceSlug,'page_id'=>$pageId,'created_at'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d H:i:s.u')]);
                }

                return $redirect;
            });
        } catch (UniqueConstraintViolationException) {
            throw new PublishedSlugAlreadyExists($sourceSlug);
        }
    }

    public function removeRedirect(string $pageId, string $sourceSlug): void
    {
        $this->connection->delete('published_page_redirects', ['source_slug'=>$sourceSlug,'page_id'=>$pageId]);
    }

    public function allActive(): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT snapshot.*
FROM published_page_routes route
JOIN published_page_snapshots snapshot ON snapshot.id = route.snapshot_id
ORDER BY snapshot.published_at DESC
SQL);

        return array_map($this->hydrate(...), $rows);
    }

    public function activeTranslations(string $translationGroupId): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
SELECT snapshot.*
FROM published_page_routes route
JOIN published_page_snapshots snapshot ON snapshot.id = route.snapshot_id
WHERE snapshot.translation_group_id = ?
ORDER BY snapshot.locale ASC
SQL, [$translationGroupId]);

        return array_map($this->hydrate(...), $rows);
    }

    private function findByRevision(string $pageId, int $revision): ?PublishedPage
    {
        $row = $this->connection->fetchAssociative(
            'SELECT * FROM published_page_snapshots WHERE page_id = ? AND source_revision = ?',
            [$pageId, $revision],
        );

        return $row === false ? null : $this->hydrate($row);
    }

    private function activate(PublishedPage $page, bool $rejectOlderThanActive): void
    {
        try {
            $this->connection->transactional(function (Connection $connection) use ($page, $rejectOlderThanActive): void {
                $this->activateUsing($connection, $page, $rejectOlderThanActive);
            });
        } catch (UniqueConstraintViolationException) {
            throw new PublishedSlugAlreadyExists($page->resolvedPublicPath());
        }
    }

    private function activateUsing(Connection $connection, PublishedPage $page, bool $rejectOlderThanActive): void
    {
        $activeRoute = $connection->fetchAssociative(
            'SELECT slug, snapshot_id FROM published_page_routes WHERE page_id = ? FOR UPDATE',
            [$page->pageId],
        );
        $previousSlug = $activeRoute === false ? null : self::stringValue($activeRoute, 'slug');
        if ($rejectOlderThanActive && $activeRoute !== false) {
            $activeSnapshotId = self::stringValue($activeRoute, 'snapshot_id');
            if ($activeSnapshotId === $page->snapshotId) {
                return;
            }
            $activeSnapshot = $connection->fetchAssociative(
                'SELECT source_revision FROM published_page_snapshots WHERE id = ?',
                [$activeSnapshotId],
            );
            if ($activeSnapshot !== false && self::intValue($activeSnapshot, 'source_revision') > $page->sourceRevision) {
                throw new NewerPageRevisionAlreadyPublished();
            }
        }
        $redirectOwner = $connection->fetchOne(
            'SELECT page_id FROM published_page_redirects WHERE source_slug = ? FOR UPDATE',
            [$page->resolvedPublicPath()],
        );

        if (is_string($redirectOwner) && $redirectOwner !== $page->pageId) {
            throw new PublishedSlugAlreadyExists($page->resolvedPublicPath());
        }

        if (is_string($previousSlug) && $previousSlug !== $page->resolvedPublicPath()) {
            $previousOwner = $connection->fetchOne(
                'SELECT page_id FROM published_page_redirects WHERE source_slug = ? FOR UPDATE',
                [$previousSlug],
            );
            if (is_string($previousOwner) && $previousOwner !== $page->pageId) {
                throw new PublishedSlugAlreadyExists($previousSlug);
            }

            $connection->delete('published_page_redirects', ['source_slug' => $previousSlug]);
            $connection->insert('published_page_redirects', [
                'source_slug' => $previousSlug,
                'page_id' => $page->pageId,
                'created_at' => $page->publishedAt->format('Y-m-d H:i:s.u'),
            ]);
        }

        $connection->delete('published_page_redirects', [
            'source_slug' => $page->resolvedPublicPath(),
            'page_id' => $page->pageId,
        ]);
        $connection->delete('published_page_routes', ['page_id' => $page->pageId]);
        $connection->insert('published_page_routes', [
            'slug' => $page->resolvedPublicPath(),
            'page_id' => $page->pageId,
            'snapshot_id' => $page->snapshotId,
        ]);
    }

    /** @param array<string, mixed> $row */
    private function hydrate(array $row): PublishedPage
    {
        $blocks = json_decode(self::stringValue($row, 'blocks'), true, flags: JSON_THROW_ON_ERROR);

        if (!is_array($blocks) || !array_is_list($blocks)) {
            throw new \UnexpectedValueException('Published blocks must be a JSON list.');
        }

        $seo = json_decode(self::stringValue($row, 'seo'), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($seo) || array_is_list($seo)) {
            throw new \UnexpectedValueException('Published SEO settings must be a JSON object.');
        }
        /** @var array<string, mixed> $seo */
        $layout = json_decode(self::stringValue($row, 'layout'), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($layout) || array_is_list($layout)) {
            throw new \UnexpectedValueException('Published layout must be a JSON object.');
        }
        $theme = $layout['theme'] ?? null;
        $template = $layout['template'] ?? null;
        $header = $layout['headerNavigationCode'] ?? null;
        $footer = $layout['footerNavigationCode'] ?? null;
        if (!is_string($theme) || !is_string($template) || ($header !== null && !is_string($header)) || ($footer !== null && !is_string($footer))) {
            throw new \UnexpectedValueException('Invalid published layout.');
        }

        $normalizedBlocks = [];
        foreach ($blocks as $block) {
            if (!is_array($block)) {
                throw new \UnexpectedValueException('Every published block must be an object.');
            }

            $id = $block['id'] ?? null;
            $type = $block['type'] ?? null;
            $data = $block['data'] ?? null;
            if (!is_string($id) || !is_string($type) || !is_array($data)) {
                throw new \UnexpectedValueException('Invalid published block.');
            }

            $normalizedData = [];
            foreach ($data as $key => $value) {
                if (!is_string($key) || !is_string($value)) {
                    throw new \UnexpectedValueException('Invalid published block field.');
                }
                $normalizedData[$key] = $value;
            }
            $normalizedBlocks[] = ['id' => $id, 'type' => $type, 'data' => $normalizedData];
        }

        return new PublishedPage(
            self::stringValue($row, 'id'),
            self::stringValue($row, 'page_id'),
            self::intValue($row, 'source_revision'),
            self::stringValue($row, 'title'),
            self::stringValue($row, 'slug'),
            $normalizedBlocks,
            self::seoValue($seo),
            new \DateTimeImmutable(self::stringValue($row, 'published_at'), new \DateTimeZone('UTC')),
            ['theme' => $theme, 'template' => $template, 'headerNavigationCode' => $header, 'footerNavigationCode' => $footer],
            self::stringValue($row, 'locale'),
            self::stringValue($row, 'translation_group_id'),
            self::stringValue($row, 'public_path'),
        );
    }

    /** @param array<string, mixed> $seo
     *  @return array{title: string, description: string, noIndex: bool, openGraphImageAssetId: ?string}
     */
    private static function seoValue(array $seo): array
    {
        $title = $seo['title'] ?? null;
        $description = $seo['description'] ?? null;
        $noIndex = $seo['noIndex'] ?? null;
        $openGraphImageAssetId = $seo['openGraphImageAssetId'] ?? null;

        if (!is_string($title) || !is_string($description) || !is_bool($noIndex) || ($openGraphImageAssetId !== null && !is_string($openGraphImageAssetId))) {
            throw new \UnexpectedValueException('Invalid published SEO settings.');
        }

        return [
            'title' => $title,
            'description' => $description,
            'noIndex' => $noIndex,
            'openGraphImageAssetId' => $openGraphImageAssetId,
        ];
    }

    /** @param array<string, mixed> $row */
    private static function stringValue(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value)) {
            throw new \UnexpectedValueException(sprintf('Column "%s" must be a string.', $key));
        }
        return $value;
    }

    /** @param array<string, mixed> $row */
    private static function intValue(array $row, string $key): int
    {
        $value = $row[$key] ?? null;
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            throw new \UnexpectedValueException(sprintf('Column "%s" must be an integer.', $key));
        }
        return (int) $value;
    }
}
