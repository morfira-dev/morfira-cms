<?php

declare(strict_types=1);

namespace Cms\Content\Infrastructure\Persistence;

use Cms\Content\Domain\PageBlock;
use Cms\Content\Domain\PageId;
use Cms\Content\Domain\PageNotFound;
use Cms\Content\Domain\PageTemplate;
use Cms\Content\Domain\PageTemplateNameConflict;
use Cms\Content\Domain\PageTemplateRepository;
use Cms\Content\Domain\PageTemplateSummary;
use Cms\Content\Domain\PageVersionConflict;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\SQLitePlatform;

final readonly class DoctrinePageTemplateRepository implements PageTemplateRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function add(PageTemplate $template, PageId $sourceId, int $sourceVersion): void
    {
        $summary = $template->summary;
        $row = [
            'id' => $summary->id->value,
            'name' => $summary->name,
            'source_locale' => $summary->sourceLocale,
            'block_count' => $summary->blockCount,
            'theme' => $summary->layout->theme,
            'template' => $summary->layout->template,
            'blocks' => json_encode(array_map(static fn (PageBlock $block): array => $block->toArray(), $template->blocks), JSON_THROW_ON_ERROR),
            'created_at' => $summary->createdAt->format('Y-m-d H:i:s.u'),
        ];
        try {
            $this->connection->transactional(static function (Connection $connection) use ($sourceId, $sourceVersion, $row): void {
                $source = $connection->createQueryBuilder()
                    ->select('version')
                    ->from('content_pages')
                    ->where('id = :sourceId')
                    ->setParameter('sourceId', $sourceId->value);
                // Keep the source row (and its media references) until the copy is committed.
                if (!$connection->getDatabasePlatform() instanceof SQLitePlatform) {
                    $source->forUpdate();
                }
                $version = $source->fetchOne();
                if ($version === false) {
                    throw new PageNotFound();
                }
                if (!is_int($version) && !(is_string($version) && ctype_digit($version))) {
                    throw new \UnexpectedValueException('A draft version must be an integer.');
                }
                if ((int) $version !== $sourceVersion) {
                    throw new PageVersionConflict();
                }
                $connection->insert('content_page_templates', $row);
            });
        } catch (UniqueConstraintViolationException) {
            throw new PageTemplateNameConflict();
        }
    }

    public function get(PageId $id): ?PageTemplate
    {
        $row = $this->connection->fetchAssociative('SELECT * FROM content_page_templates WHERE id = ?', [$id->value]);
        if ($row === false) {
            return null;
        }
        $items = json_decode(self::string($row, 'blocks'), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($items) || !array_is_list($items)) {
            throw new \UnexpectedValueException('Template blocks must be stored as a JSON list.');
        }
        $blocks = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new \UnexpectedValueException('Template blocks must be stored as objects.');
            }
            /** @var array<string, mixed> $item */
            $blocks[] = PageBlock::fromArray($item);
        }

        return new PageTemplate(self::summary($row), $blocks);
    }

    public function summaries(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT id, name, source_locale, block_count, theme, template, created_at FROM content_page_templates ORDER BY name, id',
        );

        return array_map(self::summary(...), $rows);
    }

    /** @param array<string, mixed> $row */
    private static function summary(array $row): PageTemplateSummary
    {
        $blockCount = $row['block_count'] ?? null;
        if (!is_int($blockCount) && !(is_string($blockCount) && ctype_digit($blockCount))) {
            throw new \UnexpectedValueException('Page template block count must be an integer.');
        }

        return new PageTemplateSummary(
            PageId::fromString(self::string($row, 'id')),
            self::string($row, 'name'),
            self::string($row, 'source_locale'),
            (int) $blockCount,
            self::string($row, 'theme'),
            self::string($row, 'template'),
            new \DateTimeImmutable(self::string($row, 'created_at'), new \DateTimeZone('UTC')),
        );
    }

    /** @param array<string, mixed> $row */
    private static function string(array $row, string $key): string
    {
        $value = $row[$key] ?? null;
        if (!is_string($value)) {
            throw new \UnexpectedValueException(sprintf('Column "%s" must be a string.', $key));
        }

        return $value;
    }
}
