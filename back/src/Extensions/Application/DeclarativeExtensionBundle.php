<?php

declare(strict_types=1);

namespace Cms\Extensions\Application;

use Cms\Theme\Domain\InstalledThemeManifest;

/** @phpstan-import-type ManifestData from InstalledThemeManifest */
final readonly class DeclarativeExtensionBundle
{
    /** @param non-empty-list<InstalledThemeManifest> $themes */
    private function __construct(public ExtensionManifest $extension, public array $themes)
    {
    }

    public static function isValidId(string $id): bool
    {
        return strlen($id) <= 128 && preg_match('/\A[a-z][a-z0-9]*(?:[.-][a-z0-9]+)+\z/', $id) === 1;
    }

    public static function fromJsonObject(\stdClass $payload): self
    {
        $keys = array_keys(get_object_vars($payload));
        sort($keys);
        $id = $payload->id ?? null;
        $name = $payload->name ?? null;
        $version = $payload->version ?? null;
        $provider = $payload->provider ?? null;
        $themes = $payload->themes ?? null;
        if ($keys !== ['apiVersion', 'id', 'name', 'provider', 'themes', 'version'] || $payload->apiVersion !== 1
            || !is_string($id) || !self::isValidId($id)
            || !is_string($name) || !self::isValidText($name)
            || !is_string($provider) || !self::isValidText($provider)
            || !is_string($version) || preg_match('/\A(?:0|[1-9][0-9]{0,5})(?:\.(?:0|[1-9][0-9]{0,5})){2}\z/', $version) !== 1
            || !is_array($themes) || $themes === [] || count($themes) > 8) {
            throw new \InvalidArgumentException('Invalid declarative extension manifest.');
        }

        $manifests = [];
        foreach ($themes as $theme) {
            if (!$theme instanceof \stdClass) {
                throw new \InvalidArgumentException('Bundle themes must be declarative theme manifests.');
            }
            $palette = $theme->palette ?? null;
            if (!$palette instanceof \stdClass) {
                throw new \InvalidArgumentException('Bundle themes must contain a declarative palette.');
            }
            $fields = get_object_vars($theme);
            $fields['palette'] = get_object_vars($palette);
            $manifest = InstalledThemeManifest::fromArray($fields);
            if (isset($manifests[$manifest->id])) {
                throw new \InvalidArgumentException('Bundle theme identifiers must be unique.');
            }
            $manifests[$manifest->id] = $manifest;
        }
        ksort($manifests, SORT_STRING);

        return new self(
            new ExtensionManifest($id, $name, $version, $provider, 1, ['theme.provide']),
            array_values($manifests),
        );
    }

    /** @return array{id: string, name: string, version: string, provider: string, apiVersion: int, themes: non-empty-list<ManifestData>} */
    public function toArray(): array
    {
        return [
            'id' => $this->extension->id,
            'name' => $this->extension->name,
            'version' => $this->extension->version,
            'provider' => $this->extension->provider,
            'apiVersion' => $this->extension->apiVersion,
            'themes' => array_map(static fn (InstalledThemeManifest $manifest): array => $manifest->toArray(), $this->themes),
        ];
    }

    public function canonicalJson(): string
    {
        return json_encode($this->toArray(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    public function digest(): string
    {
        return hash('sha256', $this->canonicalJson());
    }

    private static function isValidText(string $value): bool
    {
        return $value !== '' && $value === mb_trim($value) && mb_strlen($value) <= 100;
    }
}
