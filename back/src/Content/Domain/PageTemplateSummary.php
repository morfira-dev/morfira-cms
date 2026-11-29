<?php

declare(strict_types=1);

namespace Cms\Content\Domain;

final readonly class PageTemplateSummary
{
    public PageLayout $layout;

    public function __construct(
        public PageId $id,
        public string $name,
        public string $sourceLocale,
        public int $blockCount,
        string $theme,
        string $template,
        public \DateTimeImmutable $createdAt,
    ) {
        if ($name === '' || $name !== mb_trim($name) || mb_strlen($name) > 120) {
            throw new \InvalidArgumentException('A template name must contain 1 to 120 trimmed characters.');
        }
        if ($blockCount < 0) {
            throw new \InvalidArgumentException('A template block count cannot be negative.');
        }

        $this->layout = new PageLayout($theme, $template, null, null);
    }

    /** @return array{id: string, name: string, sourceLocale: string, blockCount: int, layout: array{theme: string, template: string}, createdAt: string} */
    public function toArray(): array
    {
        return [
            'id' => $this->id->value,
            'name' => $this->name,
            'sourceLocale' => $this->sourceLocale,
            'blockCount' => $this->blockCount,
            'layout' => ['theme' => $this->layout->theme, 'template' => $this->layout->template],
            'createdAt' => $this->createdAt->format(DATE_ATOM),
        ];
    }
}
