<?php

declare(strict_types=1);

namespace Cms\Content\Presentation\Http;

use Cms\Content\Application\ManageReusableSections;
use Cms\Content\Application\UpdateReusableSectionAndSyncDrafts;
use Cms\Content\Domain\PageId;
use Cms\Content\Domain\ReusableSectionConflict;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ReusableSectionController
{
    public function __construct(
        private ManageReusableSections $sections,
        private UpdateReusableSectionAndSyncDrafts $updateAndSync,
    ) {
    }

    #[Route('/api/v1/admin/sections', name: 'content.sections.list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse(['items' => $this->sections->all()]);
    }

    #[Route('/api/v1/admin/sections', name: 'content.sections.create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        return $this->write($request, null);
    }

    #[Route('/api/v1/admin/sections/{id}', name: 'content.sections.update', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['PUT'])]
    public function update(string $id, Request $request): JsonResponse
    {
        return $this->write($request, $id);
    }

    #[Route('/api/v1/admin/sections/{id}', name: 'content.sections.delete', requirements: ['id' => '[0-9a-f-]{36}'], methods: ['DELETE'])]
    public function delete(string $id): Response
    {
        try {
            $this->sections->delete($id);
            return new Response(status: 204);
        } catch (\OutOfBoundsException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 404);
        }
    }

    private function write(Request $request, ?string $id): JsonResponse
    {
        $payload = $request->toArray();
        $allowed = $id === null
            ? ['name', 'blocks', 'locale', 'translationSourceId']
            : ['name', 'blocks', 'version', 'autoSyncLinkedDrafts', 'syncLinkedDrafts'];
        $name = $payload['name'] ?? null;
        $blocks = $payload['blocks'] ?? null;
        $version = $payload['version'] ?? null;
        $locale = $payload['locale'] ?? null;
        $sourceId = $payload['translationSourceId'] ?? null;
        $autoSyncLinkedDrafts = $payload['autoSyncLinkedDrafts'] ?? null;
        if (array_diff(array_keys($payload), $allowed) !== [] || !is_string($name) || !is_array($blocks) || !array_is_list($blocks) || ($id !== null && !is_int($version))) {
            return new JsonResponse(['error' => 'Name, blocks and the expected version are required.'], 422);
        }
        if (($locale !== null && !is_string($locale)) || ($sourceId !== null && !is_string($sourceId))
            || ($sourceId === null && array_key_exists('translationSourceId', $payload))) {
            return new JsonResponse(['error' => 'Section locale and translation source must be valid strings.'], 422);
        }
        if (!is_bool($autoSyncLinkedDrafts) && ($autoSyncLinkedDrafts !== null || array_key_exists('autoSyncLinkedDrafts', $payload))) {
            return new JsonResponse(['error' => 'autoSyncLinkedDrafts must be a boolean.'], 422);
        }
        try {
            /** @var list<array<string, mixed>> $blocks */
            if ($id === null) {
                $result = $this->sections->create($name, $blocks, $locale, $sourceId);
            } else {
                [$forceSync, $excludePage] = array_key_exists('syncLinkedDrafts', $payload) ? self::syncOptions($request) : [false, null];
                $result = ($this->updateAndSync)($id, $name, $blocks, $version, $autoSyncLinkedDrafts, $forceSync, $excludePage);
            }
            return new JsonResponse($result, $id === null ? 201 : 200);
        } catch (ReusableSectionConflict $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 409);
        } catch (\OutOfBoundsException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 404);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        }
    }

    /** @return array{bool, ?PageId} */
    private static function syncOptions(Request $request): array
    {
        // The associative payload reader represents an empty object and an empty list identically.
        $payload = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
        $sync = $payload instanceof \stdClass ? ($payload->syncLinkedDrafts ?? null) : null;
        if (!$sync instanceof \stdClass || array_diff_key(get_object_vars($sync), ['excludePageId' => true, 'mode' => true]) !== []) {
            throw new \InvalidArgumentException('syncLinkedDrafts must be an object with an optional mode and excludePageId.');
        }
        $mode = property_exists($sync, 'mode') ? $sync->mode : 'once';
        if ($mode !== 'once' && $mode !== 'inherit') {
            throw new \InvalidArgumentException('syncLinkedDrafts mode must be once or inherit.');
        }
        if (!property_exists($sync, 'excludePageId')) {
            return [$mode === 'once', null];
        }
        if (!is_string($sync->excludePageId) || trim($sync->excludePageId) !== $sync->excludePageId) {
            throw new \InvalidArgumentException('excludePageId must be a page identifier.');
        }

        return [$mode === 'once', PageId::fromString($sync->excludePageId)];
    }
}
