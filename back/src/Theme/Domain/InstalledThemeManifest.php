<?php

declare(strict_types=1);

namespace Cms\Theme\Domain;

/**
 * @phpstan-type ThemePalette array{background: string, surface: string, text: string, accent: string}
 * @phpstan-type ManifestData array{formatVersion: 1, id: string, name: string, version: string, palette: ThemePalette}
 */
final readonly class InstalledThemeManifest
{
    public const TEMPLATES = ['standard' => 'Standard', 'wide' => 'Wide'];

    /** @param ThemePalette $palette */
    private function __construct(
        public string $id,
        public string $name,
        public string $version,
        public array $palette,
    ) {
    }

    /** @param array<array-key, mixed> $payload */
    public static function fromArray(array $payload): self
    {
        $keys = array_keys($payload);
        sort($keys);
        $id = $payload['id'] ?? null;
        $name = $payload['name'] ?? null;
        $version = $payload['version'] ?? null;
        $palette = $payload['palette'] ?? null;
        if ($keys !== ['formatVersion', 'id', 'name', 'palette', 'version'] || $payload['formatVersion'] !== 1
            || !is_string($id) || !is_string($name) || !is_string($version) || !is_array($palette)) {
            throw new \InvalidArgumentException('A version 1 theme manifest requires an ID, name, version and palette.');
        }
        if (!self::isValidId($id)) {
            throw new \InvalidArgumentException('The theme ID must be a lowercase slug of up to 64 characters.');
        }
        if ($name !== mb_trim($name) || $name === '' || mb_strlen($name) > 100) {
            throw new \InvalidArgumentException('The theme name must contain 1 to 100 trimmed characters.');
        }
        if (preg_match('/\A(?:0|[1-9][0-9]{0,5})(?:\.(?:0|[1-9][0-9]{0,5})){2}\z/', $version) !== 1) {
            throw new \InvalidArgumentException('The theme version must contain three numeric components of up to six digits.');
        }
        $colorKeys = array_keys($palette);
        sort($colorKeys);
        if ($colorKeys !== ['accent', 'background', 'surface', 'text']) {
            throw new \InvalidArgumentException('The theme palette requires exactly background, surface, text and accent.');
        }

        return new self($id, $name, $version, [
            'background' => self::color($palette['background']),
            'surface' => self::color($palette['surface']),
            'text' => self::color($palette['text']),
            'accent' => self::color($palette['accent']),
        ]);
    }

    public function equals(self $other): bool
    {
        return $this->id === $other->id && $this->name === $other->name
            && $this->version === $other->version && $this->palette === $other->palette;
    }

    public static function isValidId(string $id): bool
    {
        return preg_match('/\A[a-z][a-z0-9-]{0,63}\z/', $id) === 1;
    }

    /** @return ManifestData */
    public function toArray(): array
    {
        return [
            'formatVersion' => 1,
            'id' => $this->id,
            'name' => $this->name,
            'version' => $this->version,
            'palette' => $this->palette,
        ];
    }

    private static function color(mixed $color): string
    {
        if (!is_string($color) || preg_match('/\A#[0-9a-f]{6}\z/i', $color) !== 1) {
            throw new \InvalidArgumentException('Palette colors must use #RRGGBB notation.');
        }

        return strtolower($color);
    }
}
