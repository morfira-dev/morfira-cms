<?php

declare(strict_types=1);

namespace Cms\Tests\Theme\Presentation\Http;

use Cms\Theme\Application\InstallTheme;
use Cms\Theme\Infrastructure\BuiltInThemeCatalog;
use Cms\Theme\Infrastructure\CompositeThemeCatalog;
use Cms\Theme\Infrastructure\DoctrineInstalledThemeRepository;
use Cms\Theme\Presentation\Http\InstallThemeController;
use Cms\Theme\Presentation\Http\ThemeController;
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
final class InstallThemeControllerTest extends TestCase
{
    private const MANIFEST = [
        'formatVersion' => 1,
        'id' => 'steel-blue',
        'name' => 'Стальной синий',
        'version' => '2.3.4',
        'palette' => ['background' => '#AB12AB', 'surface' => '#EFEFEF', 'text' => '#010203', 'accent' => '#1122AA'],
    ];

    private InstallThemeController $install;
    private CompositeThemeCatalog $catalog;

    protected function setUp(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $configuration = new ConfigurationArray(['migrations_paths' => ['Cms\\Migrations' => dirname(__DIR__, 4) . '/migrations']]);
        $migrations = DependencyFactory::fromConnection($configuration, new ExistingConnection($connection))->getMigrationRepository();
        $migration = $migrations->getMigration(new Version('Cms\\Migrations\\Version20261129130000'))->getMigration();
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $connection->executeStatement($query->getStatement());
        }
        $builtIn = new BuiltInThemeCatalog();
        $repository = new DoctrineInstalledThemeRepository($connection);
        $this->catalog = new CompositeThemeCatalog($builtIn, $repository);
        $this->install = new InstallThemeController(new InstallTheme($builtIn, $repository));
    }

    public function testManifestInstallationPersistentlyRegistersTrustedTemplatesAndCanonicalPalette(): void
    {
        $install = $this->install;
        $response = $install(self::request(self::MANIFEST));
        self::assertSame(201, $response->getStatusCode());
        $installed = self::decode($response);
        self::assertSame([
            'id' => self::MANIFEST['id'],
            'name' => self::MANIFEST['name'],
            'version' => '2.3.4',
            'templates' => [['id' => 'standard', 'name' => 'Standard'], ['id' => 'wide', 'name' => 'Wide']],
            'regions' => ['header', 'content', 'footer'],
        ], $installed);
        self::assertTrue($this->catalog->supports('steel-blue', 'standard'));
        self::assertTrue($this->catalog->supports('steel-blue', 'wide'));
        self::assertFalse($this->catalog->supports('steel-blue', 'showcase'));
        self::assertSame('delivery/page.html.twig', $this->catalog->templatePath('steel-blue', 'wide'));
        $palette = ['background' => '#ab12ab', 'surface' => '#efefef', 'text' => '#010203', 'accent' => '#1122aa'];
        self::assertSame($palette, $this->catalog->palette('steel-blue'));

        $replay = $install(self::request([...self::MANIFEST, 'palette' => array_reverse($palette, true)]));
        self::assertSame(200, $replay->getStatusCode());
        self::assertSame($installed, self::decode($replay));
        self::assertSame(409, $install(self::request([...self::MANIFEST, 'version' => '2.3.5']))->getStatusCode());
        self::assertSame(409, $install(self::request([...self::MANIFEST, 'id' => 'morfira']))->getStatusCode());
        self::assertSame(409, $install(self::request([...self::MANIFEST, 'id' => 'atelier']))->getStatusCode());
        self::assertSame($palette, $this->catalog->palette('steel-blue'));

        $themes = self::decode((new ThemeController($this->catalog))->list())['items'];
        self::assertIsArray($themes);
        self::assertCount(3, $themes);
        self::assertSame($installed, $themes[2]);
        self::assertSame('delivery/themes/atelier/page.html.twig', $this->catalog->templatePath('atelier', 'showcase'));
        self::assertFalse($this->catalog->supports('atelier', 'standard'));
        self::assertNull($this->catalog->palette('morfira'));
        self::assertNull($this->catalog->palette('unknown'));
    }

    public function testUnsupportedFieldsTypesIdentifiersAndOversizedBodiesAreRejected(): void
    {
        $install = $this->install;
        foreach ([
            ['formatVersion' => 2],
            ['formatVersion' => '1'],
            ['templates' => ['../untrusted.twig']],
            ['css' => 'body { background: red; }'],
            ['id' => 'Theme'],
            ['id' => 'invalid/path'],
            ['id' => str_repeat('a', 65)],
            ['name' => ' Leading space'],
            ['name' => str_repeat('я', 101)],
            ['version' => '01.2.3'],
            ['version' => '1000000.2.3'],
            ['version' => '1.2.3-beta'],
            ['palette' => ['background' => '#ffffff']],
            ['palette' => [...self::MANIFEST['palette'], 'accent' => 'url(https://example.test/color)']],
            ['palette' => [...self::MANIFEST['palette'], 'font' => 'serif']],
        ] as $invalid) {
            self::assertSame(422, $install(self::request([...self::MANIFEST, ...$invalid]))->getStatusCode());
        }
        self::assertSame(422, $install(self::rawRequest('{'))->getStatusCode());
        self::assertSame(422, $install(self::rawRequest('[]'))->getStatusCode());
        $valid = json_encode(self::MANIFEST, JSON_THROW_ON_ERROR);
        $maxBytes = 16 * 1024;
        self::assertSame(413, $install(self::rawRequest(str_pad($valid, $maxBytes + 1)))->getStatusCode());
        self::assertCount(2, $this->catalog->all());
        self::assertSame(201, $install(self::rawRequest(str_pad($valid, $maxBytes)))->getStatusCode());
    }

    /** @param array<string, mixed> $manifest */
    private static function request(array $manifest): Request
    {
        return self::rawRequest(json_encode($manifest, JSON_THROW_ON_ERROR));
    }

    private static function rawRequest(string $body): Request
    {
        return Request::create('/api/v1/admin/themes/install', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: $body);
    }

    /** @return array<string, mixed> */
    private static function decode(JsonResponse $response): array
    {
        $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        /** @var array<string, mixed> $payload */
        return $payload;
    }
}
