<?php

declare(strict_types=1);

namespace Cms\Tests\Extensions\Presentation\Http;

use Cms\Extensions\Application\InstallDeclarativeExtension;
use Cms\Extensions\Application\ManageRemoteExtensions;
use Cms\Extensions\Application\RemoteExtensionCatalogSource;
use Cms\Extensions\Application\RemoteExtensionCatalogUnavailable;
use Cms\Extensions\Infrastructure\CompositeExtensionCatalog;
use Cms\Extensions\Infrastructure\CoreExtension;
use Cms\Extensions\Infrastructure\DoctrineExtensionBundleRegistry;
use Cms\Extensions\Infrastructure\DoctrineExtensionInstallTransaction;
use Cms\Extensions\Infrastructure\RegisteredExtensionCatalog;
use Cms\Extensions\Presentation\Http\ExtensionController;
use Cms\Extensions\Presentation\Http\RemoteExtensionsController;
use Cms\Theme\Application\InstallTheme;
use Cms\Theme\Domain\InstalledThemeManifest;
use Cms\Theme\Infrastructure\BuiltInThemeCatalog;
use Cms\Theme\Infrastructure\DoctrineInstalledThemeRepository;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\Configuration\Connection\ExistingConnection;
use Doctrine\Migrations\Configuration\Migration\ConfigurationArray;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Version\Version;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

#[RequiresPhpExtension('pdo_sqlite')]
final class RemoteExtensionsControllerTest extends TestCase
{
    private const PALETTE = [
        'formatVersion' => 1,
        'id' => 'alpha-waves',
        'name' => 'Waves',
        'version' => '1.0.0',
        'palette' => ['background' => '#2B45EF', 'surface' => '#FFFFFF', 'text' => '#141414', 'accent' => '#CC4422'],
    ];

    private const BUNDLE = [
        'id' => 'test.example.waves',
        'name' => 'Waves collection',
        'version' => '1.0.0',
        'provider' => 'Example',
        'apiVersion' => 1,
        'themes' => [self::PALETTE, [...self::PALETTE, 'id' => 'zulu-waves']],
    ];

    private ?string $document = null;
    private InstallDeclarativeExtension $install;
    private InstallTheme $installTheme;
    private DoctrineInstalledThemeRepository $themes;
    private ExtensionController $catalog;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $configuration = new ConfigurationArray(['migrations_paths' => ['Cms\\Migrations' => dirname(__DIR__, 4) . '/migrations']]);
        $migrations = DependencyFactory::fromConnection($configuration, new ExistingConnection($connection))->getMigrationRepository();
        foreach (['Version20261129130000', 'Version20261129140000'] as $version) {
            $migration = $migrations->getMigration(new Version('Cms\\Migrations\\' . $version))->getMigration();
            $migration->up(new Schema());
            foreach ($migration->getSql() as $query) {
                $connection->executeStatement($query->getStatement());
            }
        }
        $this->themes = new DoctrineInstalledThemeRepository($connection);
        $this->installTheme = new InstallTheme(new BuiltInThemeCatalog(), $this->themes);
        $trusted = new RegisteredExtensionCatalog([new CoreExtension()]);
        $registry = new DoctrineExtensionBundleRegistry($connection);
        $this->install = new InstallDeclarativeExtension($trusted, $registry, new DoctrineExtensionInstallTransaction($connection), $this->installTheme);
        $this->catalog = new ExtensionController(new CompositeExtensionCatalog($trusted, $registry));
    }

    public function testCanonicalBundleInstallationAndReplayAppearInTheExistingCatalog(): void
    {
        // A palette already installed independently is safe to share if its manifest matches.
        ($this->installTheme)(InstalledThemeManifest::fromArray(self::PALETTE));
        $controller = $this->controller();
        $reserved = [...self::BUNDLE, 'id' => 'cms.morfira.core-observer'];
        $this->document = self::document([self::BUNDLE, $reserved]);
        $listed = $controller->list();
        self::assertTrue($listed->headers->hasCacheControlDirective('private'));
        self::assertTrue($listed->headers->hasCacheControlDirective('no-store'));
        $items = self::items($listed);
        self::assertSame(['available', 'conflict'], array_column($items, 'state'));
        self::assertSame(['theme.provide'], $items[0]['extension']['capabilities']);
        $digest = $items[0]['sha256'];
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $digest);
        $selection = ['id' => self::BUNDLE['id'], 'sha256' => $digest];

        $this->document = self::document([[...self::BUNDLE, 'name' => 'Changed before installation']]);
        self::assertSame(409, $controller->install(self::request($selection))->getStatusCode());
        self::assertNull($this->themes->get('zulu-waves'));

        $reordered = array_reverse([...self::BUNDLE, 'themes' => array_reverse(self::BUNDLE['themes'])], true);
        $this->document = self::document([$reordered, $reserved]);
        self::assertSame($digest, self::items($controller->list())[0]['sha256']);
        $first = $controller->install(self::request($selection));
        self::assertSame(201, $first->getStatusCode());
        $replay = $controller->install(self::request($selection));
        self::assertSame(200, $replay->getStatusCode());
        self::assertSame(self::decode($first), self::decode($replay));
        self::assertSame(['installed', 'conflict'], array_column(self::items($controller->list()), 'state'));
        self::assertSame(409, $controller->install(self::request(['id' => $reserved['id'], 'sha256' => $items[1]['sha256']]))->getStatusCode());
        self::assertSame('#2b45ef', $this->themes->get('zulu-waves')?->palette['background']);

        $installedCatalog = self::decode($this->catalog->list());
        self::assertSame(1, $installedCatalog['apiVersion']);
        self::assertIsArray($installedCatalog['items']);
        self::assertCount(2, $installedCatalog['items']);
        self::assertSame(self::decode($first), $installedCatalog['items'][1]);
        $this->document = self::document([[...self::BUNDLE, 'version' => '2.0.0']]);
        self::assertSame('conflict', self::items($controller->list())[0]['state']);
        $changed = self::items($controller->list())[0]['sha256'];
        self::assertSame(409, $controller->install(self::request(['id' => self::BUNDLE['id'], 'sha256' => $changed]))->getStatusCode());
        self::assertSame($installedCatalog, self::decode($this->catalog->list()));
        $this->document = self::document([]);
        self::assertSame(404, $controller->install(self::request($selection))->getStatusCode());
    }

    public function testConflictingPaletteRollsBackTheRegistryAndAllEarlierPalettes(): void
    {
        ($this->installTheme)(InstalledThemeManifest::fromArray([
            ...self::PALETTE,
            'id' => 'zulu-waves',
            'palette' => [...self::PALETTE['palette'], 'background' => '#101010'],
        ]));
        $controller = $this->controller();
        $this->document = self::document([self::BUNDLE]);
        $item = self::items($controller->list())[0];
        self::assertSame('conflict', $item['state']);
        $installedBeforeRun = self::decode($this->catalog->list());

        $result = $controller->install(self::request(['id' => self::BUNDLE['id'], 'sha256' => $item['sha256']]));
        self::assertSame(409, $result->getStatusCode());
        self::assertNull($this->themes->get('alpha-waves'));
        self::assertSame('#101010', $this->themes->get('zulu-waves')?->palette['background']);
        self::assertSame($installedBeforeRun, self::decode($this->catalog->list()));
    }

    public function testRejectsInvalidCatalogsAndInstallRequestsWithoutPersistingAnything(): void
    {
        $controller = $this->controller();
        $valid = self::document([self::BUNDLE]);
        $this->document = $valid;
        $selection = ['id' => self::BUNDLE['id'], 'sha256' => self::items($controller->list())[0]['sha256']];
        foreach ([
            null,
            '{',
            '[]',
            '{"formatVersion":1,"items":{}}',
            self::document([self::BUNDLE, self::BUNDLE]),
            self::document([[...self::BUNDLE, 'themes' => []]]),
            self::document([[...self::BUNDLE, 'themes' => [self::PALETTE, self::PALETTE]]]),
            self::document([[...self::BUNDLE, 'themes' => array_map(static fn (int $i): array => [...self::PALETTE, 'id' => 'waves-' . $i], range(1, 9))]]),
            self::document([[...self::BUNDLE, 'capabilities' => ['page.published.observe']]]),
            self::document([[...self::BUNDLE, 'entrypoint' => 'observer.php']]),
            self::document([[...self::BUNDLE, 'themes' => [[...self::PALETTE, 'css' => 'body { background: red; }']]]]),
            self::document([[...self::BUNDLE, 'provider' => str_repeat('я', 101)]]),
            self::document([[...self::BUNDLE, 'id' => 'example.' . str_repeat('x', 121)]]),
            self::document(array_map(static fn (int $i): array => [...self::BUNDLE, 'id' => 'org.example.pack-' . $i], range(1, 51))),
        ] as $badDocument) {
            $this->document = $badDocument;
            self::assertSame(502, $controller->list()->getStatusCode());
            self::assertSame(502, $controller->install(self::request($selection))->getStatusCode());
        }
        $this->document = $valid;
        self::assertSame(422, $controller->install(self::request([...$selection, 'url' => 'https://example.test']))->getStatusCode());
        self::assertSame(422, $controller->install(self::request([...$selection, 'id' => 'invalid/extension']))->getStatusCode());
        self::assertSame(422, $controller->install(self::request([...$selection, 'sha256' => 'no']))->getStatusCode());
        self::assertSame('available', self::items($controller->list())[0]['state']);
        self::assertSame([], $this->themes->all());

        $disabled = $this->controller(configured: false);
        self::assertSame(['configured' => false, 'items' => []], self::decode($disabled->list()));
        self::assertSame(503, $disabled->install(self::request($selection))->getStatusCode());
    }

    private function controller(bool $configured = true): RemoteExtensionsController
    {
        if ($configured) {
            $source = $this->createStub(RemoteExtensionCatalogSource::class);
            $source->method('read')->willReturnCallback(fn (): string => $this->document ?? throw new RemoteExtensionCatalogUnavailable());
        } else {
            $source = $this->createMock(RemoteExtensionCatalogSource::class);
            $source->expects(self::never())->method('read');
        }
        $source->method('configured')->willReturn($configured);
        return new RemoteExtensionsController(new ManageRemoteExtensions($source, $this->install));
    }

    /** @param list<array<string, mixed>> $items */
    private static function document(array $items): string
    {
        return json_encode(['formatVersion' => 1, 'items' => $items], JSON_THROW_ON_ERROR);
    }

    /** @param array<string, mixed> $payload */
    private static function request(array $payload): Request
    {
        return Request::create('/api/v1/admin/extensions/remote', 'POST', content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function decode(JsonResponse $response): array
    {
        $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        /** @var array<string, mixed> $payload */
        return $payload;
    }

    /** @return list<array{extension: array{id: string, capabilities: list<string>}, sha256: string, state: string}> */
    private static function items(JsonResponse $response): array
    {
        self::assertSame(200, $response->getStatusCode());
        $decoded = self::decode($response);
        self::assertTrue($decoded['configured']);
        self::assertIsArray($decoded['items']);

        /** @var list<array{extension: array{id: string, capabilities: list<string>}, sha256: string, state: string}> $items */
        $items = $decoded['items'];
        return $items;
    }
}
