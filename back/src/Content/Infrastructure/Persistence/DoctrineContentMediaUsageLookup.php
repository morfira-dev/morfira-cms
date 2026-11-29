<?php

declare(strict_types=1);

namespace Cms\Content\Infrastructure\Persistence;

use Cms\Content\Application\ContentMediaUsageLookup;
use Cms\Media\Application\FindMediaReference;
use Doctrine\DBAL\Connection;

final readonly class DoctrineContentMediaUsageLookup implements ContentMediaUsageLookup
{
    public function __construct(private Connection $connection)
    {
    }

    public function references(string $assetId): array
    {
        $usages = [];
        foreach ([
            ['content_pages', 'blocks', 'page draft'],
            ['content_pages', 'seo', 'page SEO'],
            ['content_page_revisions', 'blocks', 'page revision'],
            ['content_page_revisions', 'seo', 'page revision SEO'],
            ['content_page_templates', 'blocks', 'page template'],
            ['content_entries', 'values_json', 'entry draft'],
            ['content_entry_revisions', 'values_json', 'entry revision'],
        ] as [$table, $column, $label]) {
            $rows = $this->connection->fetchFirstColumn(sprintf('SELECT %s FROM %s', $column, $table));
            foreach ($rows as $payload) {
                if (is_string($payload) && FindMediaReference::inPayload(json_decode($payload, true, flags: JSON_THROW_ON_ERROR), $assetId)) {
                    $usages[] = $label;
                    break;
                }
            }
        }

        return array_values(array_unique($usages));
    }
}
