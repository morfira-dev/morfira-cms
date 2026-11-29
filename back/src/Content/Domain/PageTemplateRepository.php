<?php

declare(strict_types=1);

namespace Cms\Content\Domain;

interface PageTemplateRepository
{
    public function add(PageTemplate $template, PageId $sourceId, int $sourceVersion): void;

    public function get(PageId $id): ?PageTemplate;

    /** @return list<PageTemplateSummary> */
    public function summaries(): array;
}
