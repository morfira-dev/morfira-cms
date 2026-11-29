<?php

declare(strict_types=1);

namespace Cms\Tests\Publishing;

use Cms\Publishing\Domain\NewerPageRevisionAlreadyPublished;
use Cms\Publishing\Domain\PagePublicationHistoryEntry;
use Cms\Publishing\Domain\PublishedPage;
use Cms\Publishing\Domain\PublishedPageRepository;
use Cms\Publishing\Domain\PublishedRedirect;
use Cms\Publishing\Domain\PublishedSlugAlreadyExists;

final class InMemoryPublishedPageRepository implements PublishedPageRepository
{
    /** @var array<string, PublishedPage> */
    private array $snapshots = [];

    /** @var array<string, string> */
    private array $routes = [];

    /** @var array<string, string> source slug to page id */
    private array $redirects = [];

    public function publish(PublishedPage $page, bool $rejectOlderThanActive = false): PublishedPage
    {
        $revisionKey = $page->pageId . ':' . $page->sourceRevision;
        $snapshot = $this->snapshots[$revisionKey] ?? $page;

        if ($rejectOlderThanActive) {
            foreach ($this->allActive() as $active) {
                if ($active->pageId === $page->pageId && $active->sourceRevision > $page->sourceRevision) {
                    throw new NewerPageRevisionAlreadyPublished();
                }
            }
        }

        $redirectOwner = $this->redirects[$snapshot->slug] ?? null;
        if ($redirectOwner !== null && $redirectOwner !== $snapshot->pageId) {
            throw new PublishedSlugAlreadyExists($snapshot->slug);
        }
        if (isset($this->routes[$snapshot->slug]) && !str_starts_with($this->routes[$snapshot->slug], $snapshot->pageId . ':')) {
            throw new PublishedSlugAlreadyExists($snapshot->slug);
        }

        $this->snapshots[$revisionKey] = $snapshot;

        foreach ($this->routes as $slug => $activeRevisionKey) {
            if (str_starts_with($activeRevisionKey, $page->pageId . ':')) {
                if ($slug !== $snapshot->slug) {
                    $this->redirects[$slug] = $snapshot->pageId;
                }
                unset($this->routes[$slug]);
            }
        }
        if (($this->redirects[$snapshot->slug] ?? null) === $snapshot->pageId) {
            unset($this->redirects[$snapshot->slug]);
        }
        $this->routes[$snapshot->slug] = $revisionKey;

        return $snapshot;
    }

    public function unpublish(string $pageId): void
    {
        foreach ($this->routes as $slug => $revisionKey) {
            if (str_starts_with($revisionKey, $pageId . ':')) {
                unset($this->routes[$slug]);
            }
        }
        foreach ($this->redirects as $slug => $redirectPageId) {
            if ($redirectPageId === $pageId) {
                unset($this->redirects[$slug]);
            }
        }
    }

    public function findBySlug(string $slug): ?PublishedPage
    {
        $revisionKey = $this->routes[$slug] ?? null;
        if ($revisionKey === null) {
            return null;
        }

        return $this->snapshots[$revisionKey] ?? null;
    }

    public function findRedirectTargetBySlug(string $slug): ?PublishedPage
    {
        $pageId = $this->redirects[$slug] ?? null;
        if ($pageId === null) {
            return null;
        }

        foreach ($this->routes as $revisionKey) {
            if (str_starts_with($revisionKey, $pageId . ':')) {
                return $this->snapshots[$revisionKey] ?? null;
            }
        }

        return null;
    }

    public function history(string $pageId, int $limit, int $offset): array
    {
        $history = [];
        foreach ($this->snapshots as $revisionKey => $snapshot) {
            if ($snapshot->pageId === $pageId) {
                $history[] = new PagePublicationHistoryEntry(
                    $snapshot->snapshotId,
                    $snapshot->sourceRevision,
                    $snapshot->title,
                    $snapshot->locale,
                    $snapshot->resolvedPublicPath(),
                    $snapshot->publishedAt,
                    ($this->routes[$snapshot->slug] ?? null) === $revisionKey,
                );
            }
        }
        usort($history, static fn (PagePublicationHistoryEntry $left, PagePublicationHistoryEntry $right): int =>
            ($right->active <=> $left->active) ?: ($right->publishedAt <=> $left->publishedAt) ?: ($left->snapshotId <=> $right->snapshotId),
        );

        return array_slice($history, $offset, $limit);
    }

    public function redirectsForPage(string $pageId): array
    {
        $target = null;
        foreach ($this->routes as $slug => $revisionKey) {
            if (str_starts_with($revisionKey, $pageId . ':')) {
                $target = $slug;
                break;
            }
        }
        if ($target === null) {
            return [];
        }

        $redirects = [];
        foreach ($this->redirects as $source => $redirectPageId) {
            if ($redirectPageId === $pageId) {
                $redirects[] = new PublishedRedirect($source, $target);
            }
        }

        return $redirects;
    }

    public function addRedirect(string $pageId, string $sourceSlug): PublishedRedirect
    {
        $target = null;
        foreach ($this->routes as $slug=>$revisionKey) if (str_starts_with($revisionKey,$pageId.':')) $target=$slug;
        if ($target===null) throw new \Cms\Publishing\Domain\PublishedPageNotActive();
        $redirect=new PublishedRedirect($sourceSlug,$target);
        if(isset($this->routes[$sourceSlug]))throw new PublishedSlugAlreadyExists($sourceSlug);
        $owner=$this->redirects[$sourceSlug]??null;if($owner!==null&&$owner!==$pageId)throw new PublishedSlugAlreadyExists($sourceSlug);
        $this->redirects[$sourceSlug]=$pageId;return $redirect;
    }

    public function removeRedirect(string $pageId, string $sourceSlug): void
    {
        if(($this->redirects[$sourceSlug]??null)===$pageId)unset($this->redirects[$sourceSlug]);
    }

    public function allActive(): array
    {
        $pages = [];
        foreach ($this->routes as $revisionKey) {
            if (isset($this->snapshots[$revisionKey])) {
                $pages[] = $this->snapshots[$revisionKey];
            }
        }

        return $pages;
    }

    public function activeTranslations(string $translationGroupId): array
    {
        return array_values(array_filter($this->allActive(), static fn (PublishedPage $page): bool => $page->resolvedTranslationGroupId() === $translationGroupId));
    }
}
