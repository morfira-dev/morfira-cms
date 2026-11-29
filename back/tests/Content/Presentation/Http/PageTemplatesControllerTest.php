<?php

declare(strict_types=1);

namespace Cms\Tests\Content\Presentation\Http;

use Cms\Content\Application\CreatePage\CreatePage;
use Cms\Content\Application\GetPage\GetPage;
use Cms\Content\Application\ListPages\ListPages;
use Cms\Content\Application\ManagePageTemplates;
use Cms\Content\Application\UpdatePage\UpdatePage;
use Cms\Content\Domain\PageId;
use Cms\Content\Domain\PageLayout;
use Cms\Content\Domain\PageSeo;
use Cms\Content\Infrastructure\Persistence\DoctrineContentMediaUsageLookup;
use Cms\Content\Infrastructure\Persistence\DoctrinePageTemplateRepository;
use Cms\Content\Presentation\Http\PageController;
use Cms\Content\Presentation\Http\PageTemplatesController;
use Cms\Tests\Content\InMemoryPageRepository;
use Cms\Tests\Content\PassThroughRichTextSanitizer;
use Doctrine\DBAL\Connection;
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
final class PageTemplatesControllerTest extends TestCase
{
    private Connection $connection;
    private InMemoryPageRepository $pages;
    private CreatePage $createPage;
    private UpdatePage $updatePage;
    private PageController $pageController;
    private PageTemplatesController $templates;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE content_pages (id TEXT PRIMARY KEY, version INTEGER NOT NULL, blocks TEXT, seo TEXT)');
        $configuration = new ConfigurationArray(['migrations_paths' => ['Cms\\Migrations' => dirname(__DIR__, 4) . '/migrations']]);
        $migrations = DependencyFactory::fromConnection($configuration, new ExistingConnection($this->connection))->getMigrationRepository();
        $migration = $migrations->getMigration(new Version('Cms\\Migrations\\Version20261129150000'))->getMigration();
        $migration->up(new Schema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }

        $this->pages = new InMemoryPageRepository();
        $repository = new DoctrinePageTemplateRepository($this->connection);
        $this->createPage = new CreatePage($this->pages, templates: $repository);
        $this->updatePage = new UpdatePage($this->pages, new PassThroughRichTextSanitizer());
        $this->pageController = new PageController(
            $this->createPage, new GetPage($this->pages), new ListPages($this->pages), $this->updatePage,
        );
        $this->templates = new PageTemplatesController(new ManagePageTemplates($this->pages, $repository));
    }

    public function testTemplatesCaptureSavedCompositionAndInstantiateIndependentFirstRevisions(): void
    {
        $source = ($this->createPage)('Source page', 'source-page', 'ru-RU');
        $heroId = PageId::new()->value;
        $imageId = PageId::new()->value;
        $assetId = PageId::new()->value;
        $blocks = [
            ['id' => $heroId, 'type' => 'hero', 'data' => ['heading' => 'First block', 'text' => 'Keep text']],
            ['id' => $imageId, 'type' => 'image', 'data' => ['assetId' => $assetId, 'alt' => 'Sample image', 'caption' => 'Keep caption']],
        ];
        $savedSource = ($this->updatePage)(
            $source->id, $source->title, $source->slug, $blocks, new PageSeo('Source SEO title', '', true, $assetId), 1,
            new PageLayout('atelier', 'showcase', 'header-code', 'footer-code'),
            sectionLinks: [['sectionId' => PageId::new()->value, 'version' => 1, 'blockIds' => [$heroId]]],
        );
        $this->connection->insert('content_pages', ['id' => $savedSource->id, 'version' => $savedSource->version]);
        $response = $this->templates->create(self::request(['name' => '  Starter layout  ', 'sourcePageId' => $source->id, 'sourceVersion' => 2]));
        self::assertSame(201, $response->getStatusCode());
        $template = self::body($response);
        self::assertSame(['id', 'name', 'sourceLocale', 'blockCount', 'layout', 'createdAt'], array_keys($template));
        self::assertSame('Starter layout', $template['name']);
        self::assertSame('ru-RU', $template['sourceLocale']);
        self::assertSame(2, $template['blockCount']);
        self::assertSame(['theme' => 'atelier', 'template' => 'showcase'], $template['layout']);
        self::assertSame(['items' => [$template]], self::body($this->templates->list()));

        ($this->updatePage)($source->id, $source->title, $source->slug, [], PageSeo::defaults(), 2, PageLayout::defaults(), sectionLinks: []);

        $targetGroup = PageId::new()->value;
        $created = $this->pageController->create(self::request([
            'title' => 'New page', 'slug' => 'new-page', 'locale' => 'pt-BR', 'translationGroupId' => $targetGroup, 'templateId' => $template['id'],
        ]));
        self::assertSame(201, $created->getStatusCode());
        $page = self::body($created);
        self::assertSame('New page', $page['title']);
        self::assertSame('new-page', $page['slug']);
        self::assertSame('pt-BR', $page['locale']);
        self::assertSame($targetGroup, $page['translationGroupId']);
        self::assertSame('draft', $page['status']);
        self::assertSame(1, $page['version']);
        self::assertSame(PageSeo::defaults()->toArray(), $page['seo']);
        self::assertSame((new PageLayout('atelier', 'showcase', null, null))->toArray(), $page['layout']);
        self::assertArrayNotHasKey('sectionLinks', $page);
        self::assertIsArray($firstBlocks = $page['blocks']);
        self::assertSame(array_column($blocks, 'type'), array_column($firstBlocks, 'type'));
        self::assertSame(array_column($blocks, 'data'), array_column($firstBlocks, 'data'));
        $sourceIds = array_column($blocks, 'id');
        $firstIds = array_column($firstBlocks, 'id');
        self::assertCount(count($sourceIds), $firstIds);
        foreach ($firstIds as $id) {
            self::assertIsString($id);
            self::assertNotContains($id, $sourceIds);
        }

        $another = self::body($this->pageController->create(self::request([
            'title' => 'Another page', 'slug' => 'another-page', 'templateId' => $template['id'],
        ])));
        self::assertSame($another['id'], $another['translationGroupId']);
        self::assertIsArray($anotherBlocks = $another['blocks']);
        $anotherIds = array_column($anotherBlocks, 'id');
        self::assertCount(count($sourceIds), $anotherIds);
        foreach ($anotherIds as $id) {
            self::assertIsString($id);
            self::assertNotContains($id, $sourceIds);
            self::assertNotContains($id, $firstIds);
        }
        self::assertIsString($page['id']);
        $revision = $this->pages->revision(PageId::fromString($page['id']), 1);
        self::assertNotNull($revision);
        self::assertSame($firstBlocks, array_map(static fn ($block): array => $block->toArray(), $revision->blocks));
    }

    public function testTemplateEndpointRejectsStaleMissingDuplicateAndMalformedInputs(): void
    {
        $source = ($this->createPage)('Blank source', 'blank-source');
        $this->connection->insert('content_pages', ['id' => $source->id, 'version' => $source->version]);
        $base = ['name' => 'Blank starter', 'sourcePageId' => $source->id, 'sourceVersion' => 1];
        self::assertSame(404, $this->templates->create(self::request([...$base, 'sourcePageId' => PageId::new()->value]))->getStatusCode());
        self::assertSame(409, $this->templates->create(self::request([...$base, 'sourceVersion' => 2]))->getStatusCode());
        foreach ([
            ['extra' => true], ['sourceVersion' => 0], ['sourceVersion' => '1'], ['name' => ' '],
            ['name' => str_repeat('а', 121)], ['name' => ' ' . str_repeat('а', 120)], ['sourcePageId' => 'invalid'],
        ] as $invalid) {
            self::assertSame(422, $this->templates->create(self::request([...$base, ...$invalid]))->getStatusCode());
        }
        self::assertSame(['items' => []], self::body($this->templates->list()));
        $captured = $this->templates->create(self::request($base));
        self::assertSame(201, $captured->getStatusCode());
        self::assertSame(0, self::body($captured)['blockCount']);
        self::assertSame(409, $this->templates->create(self::request($base))->getStatusCode());

        $page = ['title' => 'New page', 'slug' => 'new-page'];
        self::assertSame(404, $this->pageController->create(self::request([...$page, 'templateId' => PageId::new()->value]))->getStatusCode());
        foreach ([null, 3, 'invalid', PageId::new()->value . "\n"] as $invalid) {
            self::assertSame(422, $this->pageController->create(self::request([...$page, 'templateId' => $invalid]))->getStatusCode());
        }
        $legacy = $this->pageController->create(self::request($page));
        self::assertSame(201, $legacy->getStatusCode());
        self::assertSame([], self::body($legacy)['blocks']);
    }

    public function testTemplateInsertRechecksWhetherTheSavedSourceStillExistsAtTheExpectedVersion(): void
    {
        $source = ($this->createPage)('Blank source', 'blank-source');
        $payload = ['name' => 'Blank starter', 'sourcePageId' => $source->id, 'sourceVersion' => $source->version];

        // The application read sees the old snapshot, while storage observes deletion or a newer write.
        self::assertSame(404, $this->templates->create(self::request($payload))->getStatusCode());
        $this->connection->insert('content_pages', ['id' => $source->id, 'version' => $source->version + 1]);
        self::assertSame(409, $this->templates->create(self::request($payload))->getStatusCode());
        self::assertSame(['items' => []], self::body($this->templates->list()));
    }

    public function testTemplateMediaReferencesAreReportedWithoutAnyPersistedSourceDraft(): void
    {
        $source = ($this->createPage)('Media source', 'media-source');
        $assetId = PageId::new()->value;
        $richTextAssetId = PageId::new()->value;
        $savedSource = ($this->updatePage)($source->id, $source->title, $source->slug, [
            ['id' => PageId::new()->value, 'type' => 'image', 'data' => ['assetId' => $assetId, 'alt' => 'Sample image']],
            ['id' => PageId::new()->value, 'type' => 'richText', 'data' => ['content' => '<p><img src="/media/' . $richTextAssetId . '/640w.webp" alt="Image"></p>']],
        ], PageSeo::defaults(), 1);
        $this->connection->insert('content_pages', ['id' => $savedSource->id, 'version' => $savedSource->version]);
        self::assertSame(201, $this->templates->create(self::request([
            'name' => 'Reusable media layout', 'sourcePageId' => $source->id, 'sourceVersion' => 2,
        ]))->getStatusCode());

        // Source deletion leaves the template as the only persisted reference.
        $this->connection->delete('content_pages', ['id' => $savedSource->id]);
        $this->connection->executeStatement('CREATE TABLE content_page_revisions (blocks TEXT, seo TEXT)');
        $this->connection->executeStatement('CREATE TABLE content_entries (values_json TEXT)');
        $this->connection->executeStatement('CREATE TABLE content_entry_revisions (values_json TEXT)');
        $usage = new DoctrineContentMediaUsageLookup($this->connection);
        self::assertSame(['page template'], $usage->references($assetId));
        self::assertSame(['page template'], $usage->references($richTextAssetId));
        self::assertSame([], $usage->references(PageId::new()->value));
    }

    /** @param array<string, mixed> $payload */
    private static function request(array $payload): Request
    {
        return Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function body(JsonResponse $response): array
    {
        $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);

        /** @var array<string, mixed> $payload */
        return $payload;
    }
}
