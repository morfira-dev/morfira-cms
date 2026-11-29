<?php

declare(strict_types=1);

namespace Cms\Publishing\Domain;

final readonly class PagePublicationHistoryEntry
{
    public function __construct(
        public string $snapshotId,
        public int $sourceRevision,
        public string $title,
        public string $locale,
        public string $publicPath,
        public \DateTimeImmutable $publishedAt,
        public bool $active,
    ) {
    }
}
