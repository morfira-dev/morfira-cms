<?php

declare(strict_types=1);

namespace Cms\Tests\Content\Application;

use Cms\Content\Application\ManageReusableSections;
use Cms\Content\Application\PageSectionUsageLookup;
use Cms\Content\Application\RefreshSectionPlacements;
use Cms\Content\Application\UpdateReusableSectionAndSyncDrafts;
use Cms\Content\Domain\Page;
use Cms\Content\Domain\PageBlock;
use Cms\Content\Domain\PageId;
use Cms\Content\Domain\PageSlug;
use Cms\Content\Domain\PageTitle;
use Cms\Content\Domain\ReusableSection;
use Cms\Content\Domain\ReusableSectionConflict;
use Cms\Content\Domain\ReusableSectionRepository;
use Cms\Content\Presentation\Http\ReusableSectionController;
use Cms\Tests\Content\InMemoryPageRepository;
use Cms\Tests\Content\PassThroughRichTextSanitizer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class ReusableSectionTest extends TestCase
{
    private const BLOCKS = [['id' => '11111111-1111-4111-8111-111111111111', 'type' => 'hero', 'data' => ['heading' => 'Reusable']]];

    public function test_section_lifecycle_is_versioned(): void
    {
        $repository = new MemorySectionRepository();
        $service = new ManageReusableSections($repository);
        $created = $service->create('Call to action', self::BLOCKS);
        $sectionId = $created['id'];
        self::assertNull($created['locale']);
        self::assertSame($sectionId, $created['translationGroupId']);
        $updated = $service->update($sectionId, 'Primary call to action', self::BLOCKS, 1);

        self::assertSame(2, $updated['version']);
        self::assertSame('Primary call to action', $service->all()[0]['name']);
        self::assertSame($sectionId, $updated['translationGroupId']);
        $service->delete($sectionId);
        self::assertSame([], $service->all());
    }

    public function test_translations_share_a_group_and_keep_independent_versions(): void
    {
        $service = new ManageReusableSections(new MemorySectionRepository());
        $english = $service->create('Call to action', self::BLOCKS, 'en');
        $russian = $service->create('Russian call to action', self::BLOCKS, 'ru-RU', $english['id']);
        $updated = $service->update($russian['id'], 'Primary Russian call to action', self::BLOCKS, 1);

        self::assertNotSame($english['id'], $russian['id']);
        self::assertSame($english['id'], $updated['translationGroupId']);
        self::assertSame('ru-RU', $updated['locale']);
        self::assertSame(2, $updated['version']);
        self::assertSame(1, $service->get($english['id'])['version']);

        $service->delete($english['id']);
        $newEnglish = $service->create('New English call to action', self::BLOCKS, 'en', $russian['id']);
        self::assertSame($english['id'], $newEnglish['translationGroupId']);
    }

    public function test_http_requires_a_normalized_locale_and_a_unique_variant(): void
    {
        $controller = $this->controller(new MemorySectionRepository(), new InMemoryPageRepository());
        $base = ['name' => 'Call to action', 'blocks' => self::BLOCKS];
        $created = $controller->create(self::request($base));
        self::assertSame(201, $created->getStatusCode());
        $root = self::body($created);
        self::assertIsString($root['id']);
        self::assertNull($root['locale']);
        self::assertSame($root['id'], $root['translationGroupId']);

        $translated = [...$base, 'name' => 'Portuguese call to action', 'translationSourceId' => $root['id']];
        self::assertSame(422, $controller->create(self::request($translated))->getStatusCode());
        self::assertSame(422, $controller->create(self::request([...$translated, 'locale' => 'pt-br']))->getStatusCode());
        self::assertSame(422, $controller->create(self::request([...$translated, 'locale' => 'pt-BR', 'translationSourceId' => 'bad-id']))->getStatusCode());
        self::assertSame(404, $controller->create(self::request([
            ...$translated,
            'locale' => 'pt-BR',
            'translationSourceId' => '22222222-2222-4222-8222-222222222222',
        ]))->getStatusCode());

        $createdVariant = $controller->create(self::request([...$translated, 'locale' => 'pt-BR']));
        self::assertSame(201, $createdVariant->getStatusCode());
        $variant = self::body($createdVariant);
        self::assertSame('pt-BR', $variant['locale']);
        self::assertSame($root['id'], $variant['translationGroupId']);
        self::assertSame(409, $controller->create(self::request([...$translated, 'name' => 'Another Portuguese name', 'locale' => 'pt-BR']))->getStatusCode());

        self::assertIsString($variant['id']);
        self::assertSame(422, $controller->update($variant['id'], self::request([
            ...$base,
            'name' => 'Brazilian Portuguese call to action',
            'version' => 1,
            'locale' => null,
        ], 'PUT'))->getStatusCode());
        $updated = self::body($controller->update($variant['id'], self::request([
            ...$base,
            'name' => 'Brazilian Portuguese call to action',
            'version' => 1,
        ], 'PUT')));
        self::assertSame('pt-BR', $updated['locale']);
        self::assertSame($root['id'], $updated['translationGroupId']);
    }

    public function testOptInUpdatesLinkedDraftsWithTheirObservedVersionsAndExcludesCanvas(): void
    {
        $repository = new MemorySectionRepository();
        $service = new ManageReusableSections($repository);
        $section = $service->create('Shared section', self::BLOCKS);
        $pages = new InMemoryPageRepository();
        $linked = self::createDraft($pages, 'linked', $section['id']);
        $canvas = self::createDraft($pages, 'canvas', $section['id']);
        $conflict = self::createDraft($pages, 'conflict', $section['id']);
        $independent = self::createDraft($pages, 'independent');
        $usage = $this->createMock(PageSectionUsageLookup::class);
        $usage->expects(self::once())->method('forSection')->with($section['id'], 52, 0)->willReturn([
            'items' => [self::usage($linked), self::usage($canvas), [...self::usage($conflict), 'version' => 1]],
            'total' => 3,
        ]);
        $controller = $this->controller($repository, $pages, $usage);
        $blocks = [['id' => self::BLOCKS[0]['id'], 'type' => 'hero', 'data' => ['heading' => 'New source']]];
        $legacy = $controller->update($section['id'], self::request(['name' => 'Bare update', 'blocks' => $blocks, 'version' => 1], 'PUT'));
        self::assertSame(200, $legacy->getStatusCode());
        self::assertArrayNotHasKey('draftSync', self::body($legacy));
        self::assertSame(2, $pages->get($linked->id)?->version);

        $payload = [
            'name' => 'Save and sync',
            'blocks' => $blocks,
            'version' => 2,
            'syncLinkedDrafts' => ['excludePageId' => $canvas->id->value],
        ];
        $updated = $controller->update($section['id'], self::request($payload, 'PUT'));
        self::assertSame(200, $updated->getStatusCode());
        $response = self::body($updated);
        self::assertSame(3, $response['version']);
        self::assertSame([
            'items' => [
                ['pageId' => $linked->id->value, 'version' => 3, 'status' => 'updated'],
                ['pageId' => $conflict->id->value, 'version' => 2, 'status' => 'conflict'],
            ],
            'hasMore' => false,
        ], $response['draftSync']);
        $updatedDraft = $pages->get($linked->id);
        self::assertSame('New source', $updatedDraft->blocks[0]->data['heading']);
        self::assertSame(3, $updatedDraft->sectionLinks[0]['version']);
        self::assertSame('Reusable', $pages->revision($linked->id, 2)?->blocks[0]->data['heading']);
        self::assertSame($canvas, $pages->get($canvas->id));
        self::assertSame($conflict, $pages->get($conflict->id));
        self::assertSame($independent, $pages->get($independent->id));

        self::assertSame(409, $controller->update($section['id'], self::request($payload, 'PUT'))->getStatusCode());
        self::assertSame($updatedDraft, $pages->get($linked->id));
    }

    public function testSyncScopeIsBoundedToFiftyCandidates(): void
    {
        $repository = new MemorySectionRepository();
        $section = (new ManageReusableSections($repository))->create('Shared section', self::BLOCKS);
        $pages = new InMemoryPageRepository();
        $candidates = [];
        for ($index = 0; $index < 52; ++$index) {
            $candidates[] = self::createDraft($pages, 'page-' . $index, $section['id']);
        }
        $usage = $this->createMock(PageSectionUsageLookup::class);
        $usage->expects(self::once())->method('forSection')->with($section['id'], 52, 0)->willReturn([
            'items' => array_map(self::usage(...), $candidates),
            'total' => 52,
        ]);
        $controller = $this->controller($repository, $pages, $usage);
        $response = $controller->update($section['id'], self::request([
            'name' => 'Updated section',
            'blocks' => self::BLOCKS,
            'version' => 1,
            'syncLinkedDrafts' => ['excludePageId' => $candidates[0]->id->value],
        ], 'PUT'));
        self::assertSame(200, $response->getStatusCode());
        $result = self::body($response)['draftSync'];
        self::assertIsArray($result);
        self::assertSame(true, $result['hasMore']);
        self::assertIsArray($items = $result['items']);
        self::assertCount(50, $items);
        self::assertSame(2, $pages->get($candidates[0]->id)?->version);
        self::assertSame(3, $pages->get($candidates[50]->id)?->version);
        self::assertSame(2, $pages->get($candidates[51]->id)?->version);
    }

    public function testConcurrentSectionUpdateInterruptsSyncAfterTheOriginalSave(): void
    {
        $repository = new MemorySectionRepository();
        $service = new ManageReusableSections($repository);
        $section = $service->create('Shared section', self::BLOCKS);
        $pages = new InMemoryPageRepository();
        $linked = self::createDraft($pages, 'linked', $section['id']);
        $usage = $this->createMock(PageSectionUsageLookup::class);
        $usage->expects(self::once())->method('forSection')->with($section['id'], 51, 0)->willReturnCallback(
            static function () use ($service, $section, $linked): array {
                $service->update($section['id'], 'Later update', self::BLOCKS, 2);

                return ['items' => [self::usage($linked)], 'total' => 1];
            },
        );
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error');
        $controller = $this->controller($repository, $pages, $usage, $logger);
        $response = $controller->update($section['id'], self::request([
            'name' => 'Updated section',
            'blocks' => self::BLOCKS,
            'version' => 1,
            'syncLinkedDrafts' => (object) [],
        ], 'PUT'));
        self::assertSame(200, $response->getStatusCode());
        $updated = self::body($response);
        self::assertSame(2, $updated['version']);
        self::assertSame(['items' => [], 'hasMore' => false, 'interrupted' => true], $updated['draftSync']);
        self::assertSame(3, $service->get($section['id'])['version']);
        self::assertSame($linked, $pages->get($linked->id));
    }

    public function testInvalidSyncOptionsDoNotSaveTheSection(): void
    {
        $repository = new MemorySectionRepository();
        $service = new ManageReusableSections($repository);
        $section = $service->create('Shared section', self::BLOCKS);
        $controller = $this->controller($repository, new InMemoryPageRepository());
        foreach ([
            null, false, [], ['excludePageId' => null], ['excludePageId' => 'invalid'],
            ['excludePageId' => PageId::new()->value . "\n"], ['unexpected' => true], ['mode' => null],
            ['mode' => true], ['mode' => 'unknown'],
        ] as $invalid) {
            $response = $controller->update($section['id'], self::request([
                'name' => 'Updated section',
                'blocks' => self::BLOCKS,
                'version' => 1,
                'syncLinkedDrafts' => $invalid,
            ], 'PUT'));
            self::assertSame(422, $response->getStatusCode());
        }
        foreach ([null, 1, 'true'] as $invalidPolicy) {
            $response = $controller->update($section['id'], self::request([
                'name' => 'Updated section',
                'blocks' => self::BLOCKS,
                'version' => 1,
                'autoSyncLinkedDrafts' => $invalidPolicy,
            ], 'PUT'));
            self::assertSame(422, $response->getStatusCode());
        }
        self::assertSame(1, $service->get($section['id'])['version']);
    }

    public function testPersistedAutoSyncIsInheritedAndCanBeDisabledOrOverriddenOnce(): void
    {
        $repository = new MemorySectionRepository();
        $service = new ManageReusableSections($repository);
        $section = $service->create('Shared section', self::BLOCKS);
        self::assertArrayNotHasKey('autoSyncLinkedDrafts', $section);
        $pages = new InMemoryPageRepository();
        $linked = self::createDraft($pages, 'linked', $section['id']);
        $canvas = self::createDraft($pages, 'canvas', $section['id']);
        $usage = $this->createMock(PageSectionUsageLookup::class);
        $usage->expects(self::exactly(3))->method('forSection')->willReturnCallback(
            static function (string $sectionId, int $limit, int $offset) use ($pages, $linked, $canvas, $section, $service): array {
                self::assertSame($section['id'], $sectionId);
                self::assertSame(0, $offset);
                self::assertSame($service->get($sectionId)['version'] === 2 ? 52 : 51, $limit);
                $savedDraft = $pages->get($linked->id);
                $savedCanvas = $pages->get($canvas->id);
                self::assertNotNull($savedDraft);
                self::assertNotNull($savedCanvas);

                return ['items' => [self::usage($savedDraft), self::usage($savedCanvas)], 'total' => 2];
            },
        );
        $controller = $this->controller($repository, $pages, $usage);
        $base = ['name' => 'Shared section', 'blocks' => self::BLOCKS];

        $enabled = $controller->update($section['id'], self::request([
            ...$base,
            'version' => 1,
            'autoSyncLinkedDrafts' => true,
            'syncLinkedDrafts' => ['mode' => 'inherit', 'excludePageId' => $canvas->id->value],
        ], 'PUT'));
        self::assertSame(200, $enabled->getStatusCode());
        self::assertTrue(self::body($enabled)['autoSyncLinkedDrafts']);
        self::assertSame(['items' => [['pageId' => $linked->id->value, 'version' => 3, 'status' => 'updated']], 'hasMore' => false], self::body($enabled)['draftSync']);
        self::assertSame($canvas, $pages->get($canvas->id));

        $translated = $service->create('Localized section', self::BLOCKS, 'ru-RU', $section['id']);
        self::assertArrayNotHasKey('autoSyncLinkedDrafts', $translated);
        $inherited = $controller->update($section['id'], self::request([...$base, 'version' => 2], 'PUT'));
        self::assertSame(200, $inherited->getStatusCode());
        $inheritedBody = self::body($inherited);
        self::assertTrue($inheritedBody['autoSyncLinkedDrafts']);
        self::assertArrayHasKey('draftSync', $inheritedBody);
        self::assertSame(3, $pages->get($canvas->id)->sectionLinks[0]['version']);

        $disabled = $controller->update($section['id'], self::request([
            ...$base, 'version' => 3, 'autoSyncLinkedDrafts' => false, 'syncLinkedDrafts' => ['mode' => 'inherit'],
        ], 'PUT'));
        self::assertSame(200, $disabled->getStatusCode());
        $disabledBody = self::body($disabled);
        self::assertArrayNotHasKey('autoSyncLinkedDrafts', $disabledBody);
        self::assertArrayNotHasKey('draftSync', $disabledBody);
        self::assertSame(3, $pages->get($canvas->id)->sectionLinks[0]['version']);

        $manual = $controller->update($section['id'], self::request([...$base, 'version' => 4, 'syncLinkedDrafts' => ['mode' => 'once']], 'PUT'));
        self::assertSame(200, $manual->getStatusCode());
        $manualBody = self::body($manual);
        self::assertArrayNotHasKey('autoSyncLinkedDrafts', $manualBody);
        self::assertArrayHasKey('draftSync', $manualBody);
        self::assertSame(5, $pages->get($canvas->id)->sectionLinks[0]['version']);

        $stale = $controller->update($section['id'], self::request([...$base, 'version' => 4, 'autoSyncLinkedDrafts' => true], 'PUT'));
        self::assertSame(409, $stale->getStatusCode());
        self::assertArrayNotHasKey('autoSyncLinkedDrafts', $service->get($section['id']));
    }

    private function controller(
        ReusableSectionRepository $sections,
        InMemoryPageRepository $pages,
        ?PageSectionUsageLookup $usage = null,
        ?LoggerInterface $logger = null,
    ): ReusableSectionController {
        $manage = new ManageReusableSections($sections);
        $sync = new UpdateReusableSectionAndSyncDrafts(
            $manage,
            $usage ?? $this->createStub(PageSectionUsageLookup::class),
            new RefreshSectionPlacements($pages, $sections, new PassThroughRichTextSanitizer()),
            $logger ?? new NullLogger(),
        );

        return new ReusableSectionController($manage, $sync);
    }

    private static function createDraft(InMemoryPageRepository $pages, string $slug, ?string $sectionId = null): Page
    {
        $now = new \DateTimeImmutable('2026-11-29T00:00:00Z');
        $page = Page::draft(PageId::new(), new PageTitle($slug), new PageSlug($slug), $now);
        $pages->add($page);
        $block = PageBlock::fromArray([...self::BLOCKS[0], 'id' => PageId::new()->value]);
        $links = $sectionId === null ? [] : [['sectionId' => $sectionId, 'version' => 1, 'blockIds' => [$block->id]]];
        $draft = $page->revise($page->title, $page->slug, [$block], $page->seo, $now, sectionLinks: $links);
        $pages->save($draft, $page->version);

        return $draft;
    }

    /** @return array{pageId: string, title: string, slug: string, locale: string, version: int, placements: non-empty-list<array{sectionId: string, version: int, blockIds: non-empty-list<string>}>} */
    private static function usage(Page $page): array
    {
        $placements = $page->sectionLinks;
        if ($placements === []) {
            throw new \LogicException('Usage fixtures require a linked placement.');
        }

        return [
            'pageId' => $page->id->value,
            'title' => $page->title->value,
            'slug' => $page->slug->value,
            'locale' => $page->locale,
            'version' => $page->version,
            'placements' => $placements,
        ];
    }

    /** @param array<string, mixed> $payload */
    private static function request(array $payload, string $method = 'POST'): Request
    {
        return Request::create('/', $method, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /** @return array<string, mixed> */
    private static function body(JsonResponse $response): array
    {
        $responseBody = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($responseBody);

        /** @var array<string, mixed> $responseBody */
        return $responseBody;
    }
}

final class MemorySectionRepository implements ReusableSectionRepository
{
    /** @var array<string, ReusableSection> */
    private array $items = [];

    public function all(): array { return array_values($this->items); }
    public function get(string $id): ?ReusableSection { return $this->items[$id] ?? null; }
    public function add(ReusableSection $section): void
    {
        foreach ($this->items as $existing) {
            if ($existing->name === $section->name || ($existing->translationGroupId === $section->translationGroupId && $existing->locale === $section->locale)) {
                throw new ReusableSectionConflict();
            }
        }
        $this->items[$section->id] = $section;
    }
    public function save(ReusableSection $section, int $expectedVersion): void
    {
        if (($this->items[$section->id]->version ?? null) !== $expectedVersion) throw new ReusableSectionConflict();
        $this->items[$section->id] = $section;
    }
    public function remove(string $id): bool
    {
        if (!isset($this->items[$id])) return false;
        unset($this->items[$id]);
        return true;
    }
}
