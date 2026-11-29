<?php

declare(strict_types=1);

namespace Cms\Content\Domain;

final readonly class PageTemplate
{
    /** @param list<PageBlock> $blocks */
    public function __construct(public PageTemplateSummary $summary, public array $blocks)
    {
        if ($summary->blockCount !== count($blocks)) {
            throw new \InvalidArgumentException('A template block count must match its composition.');
        }
    }

    /** @return list<PageBlock> */
    public function instantiateBlocks(): array
    {
        return array_map(static fn (PageBlock $block): PageBlock => $block->copyWithFreshId(), $this->blocks);
    }
}
