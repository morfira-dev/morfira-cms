<?php

declare(strict_types=1);

namespace Cms\Tests\Theme\Presentation\Http;

use Cms\Theme\Application\InstallTheme;
use Cms\Theme\Application\ManageRemoteThemes;
use Cms\Theme\Application\RemoteThemeCatalogSource;
use Cms\Theme\Application\RemoteThemeCatalogUnavailable;
use Cms\Theme\Domain\InstalledThemeManifest;
use Cms\Theme\Domain\InstalledThemeRepository;
use Cms\Theme\Infrastructure\BuiltInThemeCatalog;
use Cms\Theme\Presentation\Http\RemoteThemesController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class RemoteThemesControllerTest extends TestCase
{
    private const MANIFEST = [
        'formatVersion' => 1,
        'id' => 'tide-pool',
        'name' => 'Tide Pool',
        'version' => '2.0.0',
        'palette' => ['background' => '#AB12AB', 'surface' => '#EFEFEF', 'text' => '#010203', 'accent' => '#1122AA'],
    ];

    private ?string $document = null;

    public function testListsStatesAndUsesTheRefetchedCanonicalDigestForInstallation(): void
    {
        $localConflict = [...self::MANIFEST, 'id' => 'local', 'version' => '3.0.0'];
        $reserved = [...self::MANIFEST, 'id' => 'morfira'];
        $install = $this->createInstaller();
        $install(InstalledThemeManifest::fromArray([...$localConflict, 'version' => '1.0.0']));
        $controller = $this->controller($install);
        $this->document = self::catalog([self::MANIFEST, $reserved, $localConflict]);

        $response = $controller->list();
        self::assertSame(200, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $items = self::items($response);
        self::assertSame(['available', 'conflict', 'conflict'], array_column($items, 'state'));
        self::assertSame('tide-pool', $items[0]['theme']['id']);
        $digest = $items[0]['sha256'];
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $digest);

        $this->document = self::catalog([[...self::MANIFEST, 'name' => 'Changed before installation']]);
        self::assertSame(409, $controller->install(self::request(['id' => 'tide-pool', 'sha256' => $digest]))->getStatusCode());
        self::assertSame('available', self::items($controller->list())[0]['state']);

        $reordered = array_reverse([...self::MANIFEST, 'palette' => [
            'accent' => '#1122aa', 'text' => '#010203', 'surface' => '#efefef', 'background' => '#ab12ab',
        ]], true);
        $this->document = self::catalog([$reordered, $reserved, $localConflict]);
        self::assertSame($digest, self::items($controller->list())[0]['sha256']);
        $created = $controller->install(self::request(['id' => 'tide-pool', 'sha256' => $digest]));
        self::assertSame(201, $created->getStatusCode());
        $replay = $controller->install(self::request(['id' => 'tide-pool', 'sha256' => $digest]));
        self::assertSame(200, $replay->getStatusCode());
        self::assertSame(self::decode($created), self::decode($replay));
        $items = self::items($controller->list());
        self::assertSame(['installed', 'conflict', 'conflict'], array_column($items, 'state'));
        self::assertSame(409, $controller->install(self::request(['id' => 'morfira', 'sha256' => $items[1]['sha256']]))->getStatusCode());
        self::assertSame(409, $controller->install(self::request(['id' => 'local', 'sha256' => $items[2]['sha256']]))->getStatusCode());

        $changed = [...self::MANIFEST, 'palette' => [...self::MANIFEST['palette'], 'accent' => '#ffffff']];
        $this->document = self::catalog([$changed]);
        self::assertSame(409, $controller->install(self::request(['id' => 'tide-pool', 'sha256' => $digest]))->getStatusCode());
        $changedItem = self::items($controller->list())[0];
        self::assertNotSame($digest, $changedItem['sha256']);
        self::assertSame('conflict', $changedItem['state']);

        $this->document = self::catalog([]);
        self::assertSame(404, $controller->install(self::request(['id' => 'tide-pool', 'sha256' => $digest]))->getStatusCode());
    }

    public function testDoesNotInstallAnyManifestFromAnInvalidOrUnavailableCatalog(): void
    {
        $controller = $this->controller($this->createInstaller());
        $valid = self::catalog([self::MANIFEST]);
        $this->document = $valid;
        $digest = self::items($controller->list())[0]['sha256'];
        $selection = ['id' => 'tide-pool', 'sha256' => $digest];
        foreach ([
            null,
            '{',
            '[]',
            '{"formatVersion":1,"items":{}}',
            '{"formatVersion":"1","items":[]}',
            '{"formatVersion":1,"items":[],"url":"https://example.test"}',
            self::catalog([self::MANIFEST, self::MANIFEST]),
            self::catalog([self::MANIFEST, [...self::MANIFEST, 'id' => 'unsafe', 'css' => 'body { background: red; }']]),
            self::catalog(array_map(static fn (int $i): array => [...self::MANIFEST, 'id' => 'tide-pool-' . $i], range(1, 51))),
        ] as $badDocument) {
            $this->document = $badDocument;
            $list = $controller->list();
            self::assertSame(502, $list->getStatusCode());
            self::assertSame(['error' => 'The remote theme catalog is unavailable.'], self::decode($list));
            self::assertSame(502, $controller->install(self::request($selection))->getStatusCode());
        }
        $this->document = $valid;
        self::assertSame('available', self::items($controller->list())[0]['state']);
    }

    public function testHandlesDisabledCatalogAndStrictInstallInputs(): void
    {
        $controller = $this->controller($this->createInstaller(), configured: false);
        $list = $controller->list();
        self::assertSame(200, $list->getStatusCode());
        self::assertSame(['configured' => false, 'items' => []], self::decode($list));
        $selection = ['id' => 'tide-pool', 'sha256' => str_repeat('0', 64)];
        self::assertSame(503, $controller->install(self::request($selection))->getStatusCode());
        foreach ([
            '{', '[]',
            json_encode([...$selection, 'source' => 'https://example.test'], JSON_THROW_ON_ERROR),
            json_encode([...$selection, 'id' => 'invalid/theme'], JSON_THROW_ON_ERROR),
            json_encode([...$selection, 'sha256' => str_repeat('A', 64)], JSON_THROW_ON_ERROR),
            json_encode([...$selection, 'sha256' => 'bad'], JSON_THROW_ON_ERROR),
            str_pad(json_encode($selection, JSON_THROW_ON_ERROR), 1025),
        ] as $body) {
            self::assertSame(422, $controller->install(self::request($body))->getStatusCode());
        }
    }

    private function controller(InstallTheme $install, bool $configured = true): RemoteThemesController
    {
        if ($configured) {
            $source = $this->createStub(RemoteThemeCatalogSource::class);
            $source->method('read')->willReturnCallback(fn (): string => $this->document ?? throw new RemoteThemeCatalogUnavailable());
        } else {
            $source = $this->createMock(RemoteThemeCatalogSource::class);
            $source->expects(self::never())->method('read');
        }
        $source->method('configured')->willReturn($configured);

        return new RemoteThemesController(new ManageRemoteThemes($source, $install));
    }

    private function createInstaller(): InstallTheme
    {
        return new InstallTheme(new BuiltInThemeCatalog(), new class implements InstalledThemeRepository {
            /** @var array<string, InstalledThemeManifest> */
            private array $manifests = [];

            public function all(): array
            {
                return array_values($this->manifests);
            }

            public function get(string $id, bool $currentRead = false): ?InstalledThemeManifest
            {
                return $this->manifests[$id] ?? null;
            }

            public function add(InstalledThemeManifest $manifest): bool
            {
                if (isset($this->manifests[$manifest->id])) {
                    return false;
                }

                $this->manifests[$manifest->id] = $manifest;
                return true;
            }
        });
    }

    /** @param list<array<string, mixed>> $items */
    private static function catalog(array $items): string
    {
        return json_encode(['formatVersion' => 1, 'items' => $items], JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed>|string $payload */
    private static function request(array|string $payload): Request
    {
        $body = is_array($payload) ? json_encode($payload, JSON_THROW_ON_ERROR) : $payload;

        return Request::create('/api/v1/admin/themes/remote', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
    }

    /** @return array<string, mixed> */
    private static function decode(JsonResponse $response): array
    {
        $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        /** @var array<string, mixed> $payload */
        return $payload;
    }

    /** @return list<array{theme: array{id: string}, sha256: string, state: string}> */
    private static function items(JsonResponse $response): array
    {
        $decoded = self::decode($response);
        self::assertTrue($decoded['configured']);
        self::assertIsArray($decoded['items']);

        /** @var list<array{theme: array{id: string}, sha256: string, state: string}> $items */
        $items = $decoded['items'];
        return $items;
    }
}
