<?php

declare(strict_types=1);

namespace Cms\Theme\Infrastructure;

use Cms\Theme\Application\ThemeCatalog;
use Cms\Theme\Application\ThemeView;
use Cms\Theme\Domain\InstalledThemeManifest;
use Cms\Theme\Domain\InstalledThemeRepository;

final readonly class CompositeThemeCatalog implements ThemeCatalog
{
    public function __construct(private BuiltInThemeCatalog $builtInThemes, private InstalledThemeRepository $installedThemes)
    {
    }

    public function all(): array
    {
        return [...$this->builtInThemes->all(), ...array_map(ThemeView::fromInstalledManifest(...), $this->installedThemes->all())];
    }

    public function supports(string $theme, string $template): bool
    {
        if ($this->builtInThemes->has($theme)) {
            return $this->builtInThemes->supports($theme, $template);
        }

        return isset(InstalledThemeManifest::TEMPLATES[$template]) && $this->installedThemes->get($theme) !== null;
    }

    public function templatePath(string $theme, string $template): string
    {
        if ($this->builtInThemes->has($theme)) {
            return $this->builtInThemes->templatePath($theme, $template);
        }
        if (!$this->supports($theme, $template)) {
            throw new \InvalidArgumentException('Unsupported theme or template.');
        }

        return $this->builtInThemes->templatePath('morfira', $template);
    }

    public function palette(string $theme): ?array
    {
        return $this->builtInThemes->has($theme) ? null : $this->installedThemes->get($theme)?->palette;
    }
}
