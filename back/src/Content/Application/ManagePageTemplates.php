<?php

declare(strict_types=1);

namespace Cms\Content\Application;

use Cms\Content\Domain\PageId;
use Cms\Content\Domain\PageNotFound;
use Cms\Content\Domain\PageRepository;
use Cms\Content\Domain\PageTemplate;
use Cms\Content\Domain\PageTemplateRepository;
use Cms\Content\Domain\PageTemplateSummary;
use Cms\Content\Domain\PageVersionConflict;

final readonly class ManagePageTemplates
{
    public function __construct(private PageRepository $pages, private PageTemplateRepository $templates)
    {
    }

    /** @return list<PageTemplateSummary> */
    public function list(): array
    {
        return $this->templates->summaries();
    }

    public function capture(string $name, PageId $sourcePageId, int $sourceVersion): PageTemplateSummary
    {
        $trimmedName = mb_trim($name);
        if ($trimmedName === '' || mb_strlen($name) > 120) {
            throw new \InvalidArgumentException('A template name must contain 1 to 120 characters.');
        }
        $source = $this->pages->get($sourcePageId) ?? throw new PageNotFound();
        if ($source->version !== $sourceVersion) {
            throw new PageVersionConflict();
        }

        $summary = new PageTemplateSummary(
            PageId::new(),
            $trimmedName,
            $source->locale,
            count($source->blocks),
            $source->layout->theme,
            $source->layout->template,
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
        );
        $this->templates->add(new PageTemplate($summary, $source->blocks), $sourcePageId, $sourceVersion);

        return $summary;
    }
}
