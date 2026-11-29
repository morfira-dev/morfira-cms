<?php

declare(strict_types=1);

namespace Cms\Content\Application\CreatePage;

use Cms\Content\Application\PageView;
use Cms\Content\Domain\Page;
use Cms\Content\Domain\PageId;
use Cms\Content\Domain\PageRepository;
use Cms\Content\Domain\PageSlug;
use Cms\Content\Domain\PageTemplateNotFound;
use Cms\Content\Domain\PageTemplateRepository;
use Cms\Content\Domain\PageTitle;
use Cms\Settings\Application\GetSiteSettings;

final readonly class CreatePage
{
    public function __construct(
        private PageRepository $pages,
        private ?GetSiteSettings $siteSettings = null,
        private ?PageTemplateRepository $templates = null,
    ) {
    }

    public function __invoke(string $title, string $slug, ?string $locale = null, ?string $translationGroupId = null, ?PageId $templateId = null): PageView
    {
        $template = $templateId === null ? null : ($this->templates?->get($templateId) ?? throw new PageTemplateNotFound());
        $locale ??= $this->siteSettings === null ? 'en' : ($this->siteSettings)()->defaultLocale;
        $page = Page::draft(
            PageId::new(),
            new PageTitle($title),
            new PageSlug($slug),
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
            $locale,
            $translationGroupId,
            $template?->instantiateBlocks() ?? [],
            $template?->summary->layout,
        );

        $this->pages->add($page);

        return PageView::fromPage($page);
    }
}
