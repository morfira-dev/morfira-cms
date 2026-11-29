<?php

declare(strict_types=1);

namespace Cms\Theme\Infrastructure;

use Cms\Shared\Infrastructure\PinnedHttpsCatalog;
use Cms\Shared\Infrastructure\PinnedHttpsCatalogUnavailable;
use Cms\Theme\Application\RemoteThemeCatalogSource;
use Cms\Theme\Application\RemoteThemeCatalogUnavailable;

final readonly class HttpsRemoteThemeCatalogSource implements RemoteThemeCatalogSource
{
    private PinnedHttpsCatalog $catalog;

    /**
     * @param (\Closure(string): list<string>)|null $resolve
     * @param (\Closure(string, string, int): array{status: int, body: string})|null $fetch
     */
    public function __construct(?string $url, ?string $sha256, ?\Closure $resolve = null, ?\Closure $fetch = null)
    {
        $this->catalog = new PinnedHttpsCatalog($url, $sha256, $resolve, $fetch, 'Morfira CMS Theme Catalog');
    }

    public function configured(): bool
    {
        return $this->catalog->configured();
    }

    public function read(): string
    {
        try {
            return $this->catalog->read();
        } catch (PinnedHttpsCatalogUnavailable) {
            throw new RemoteThemeCatalogUnavailable();
        }
    }
}
