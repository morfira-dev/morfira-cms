<?php

declare(strict_types=1);

namespace Cms\Publishing\Application\PublishPage;

use Cms\Content\Domain\Page;
use Cms\Content\Domain\PageBlock;
use Cms\Content\Domain\PageId;
use Cms\Content\Domain\PageNotFound;
use Cms\Content\Domain\PageRepository;
use Cms\Content\Domain\PageRevision;
use Cms\Content\Domain\PageVersionConflict;
use Cms\Publishing\Application\PublishedPageView;
use Cms\Publishing\Application\AssertPublicMedia;
use Cms\Publishing\Application\RequirePagePublicationApproval;
use Cms\Publishing\Domain\PagePublicationRequiresApproval;
use Cms\Publishing\Domain\PublishedPage;
use Cms\Publishing\Domain\PublishedPageRepository;
use Cms\Extensions\Application\PagePublishedContext;
use Cms\Extensions\Application\PagePublishedHookBus;
use Cms\Theme\Application\ThemeCatalog;
use Cms\Settings\Application\GetSiteSettings;
use Cms\Settings\Application\SiteSettingsView;

final readonly class PublishPage
{
    public function __construct(
        private PageRepository $drafts,
        private PublishedPageRepository $publishedPages,
        private ?ThemeCatalog $themes = null,
        private ?PagePublishedHookBus $extensions = null,
        private ?GetSiteSettings $siteSettings = null,
        private ?AssertPublicMedia $publicMedia = null,
        private ?RequirePagePublicationApproval $requireApproval = null,
    ) {
    }

    public function __invoke(string $pageId, int $expectedVersion): PublishedPageView
    {
        $draft = $this->drafts->get(PageId::fromString($pageId));

        if ($draft === null) {
            throw new PageNotFound();
        }

        if ($draft->version !== $expectedVersion) {
            throw new PageVersionConflict();
        }

        $settings = $this->siteSettings === null ? null : ($this->siteSettings)();
        if ($this->requireApproval !== null) {
            ($this->requireApproval)($draft->id, $draft->version, $settings);
        } elseif ($settings?->requirePageApproval === true) {
            throw new PagePublicationRequiresApproval();
        }

        return $this->publish($draft->id, $draft, $settings);
    }

    public function publishReviewedRevision(PageId $pageId, PageRevision $revision): PublishedPageView
    {
        $settings = $this->siteSettings === null ? null : ($this->siteSettings)();

        return $this->publish($pageId, $revision, $settings);
    }

    private function publish(PageId $pageId, Page|PageRevision $source, ?SiteSettingsView $settings): PublishedPageView
    {
        $layout = $source instanceof Page ? $source->layout : $source->resolvedLayout();
        if ($this->publicMedia !== null) {
            $assetIds = [];
            foreach ($source->blocks as $block) {
                if ($block->type === 'image' && isset($block->data['assetId'])) {
                    $assetIds[] = $block->data['assetId'];
                }
            }
            if ($source->seo->openGraphImageAssetId !== null) {
                $assetIds[] = $source->seo->openGraphImageAssetId;
            }
            ($this->publicMedia)($assetIds);
        }
        if ($this->themes !== null && !$this->themes->supports($layout->theme, $layout->template)) {
            throw new \InvalidArgumentException('Unsupported theme or template.');
        }

        $defaultLocale = $settings->defaultLocale ?? 'en';
        $publicPath = $source->locale === $defaultLocale ? $source->slug->value : $source->locale . '/' . $source->slug->value;
        $snapshot = new PublishedPage(
            self::newUuid(),
            $pageId->value,
            $source instanceof Page ? $source->version : $source->revision,
            $source->title->value,
            $source->slug->value,
            array_map(static fn (PageBlock $block): array => $block->toArray(), $source->blocks),
            $source->seo->toArray(),
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            $layout->toArray(),
            $source->locale,
            $source instanceof Page ? $source->translationGroupId : $source->resolvedTranslationGroupId(),
            $publicPath,
        );

        $published = $this->publishedPages->publish(
            $snapshot,
            rejectOlderThanActive: $source instanceof PageRevision || $settings?->requirePageApproval === true,
        );
        $this->extensions?->dispatch(new PagePublishedContext($published->pageId, $published->snapshotId, $published->sourceRevision, $published->slug));

        return PublishedPageView::fromPublishedPage($published);
    }

    private static function newUuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));
    }
}
