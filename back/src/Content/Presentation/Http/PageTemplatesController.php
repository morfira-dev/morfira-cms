<?php

declare(strict_types=1);

namespace Cms\Content\Presentation\Http;

use Cms\Content\Application\ManagePageTemplates;
use Cms\Content\Domain\PageId;
use Cms\Content\Domain\PageNotFound;
use Cms\Content\Domain\PageTemplateNameConflict;
use Cms\Content\Domain\PageTemplateSummary;
use Cms\Content\Domain\PageVersionConflict;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class PageTemplatesController
{
    public function __construct(private ManagePageTemplates $templates)
    {
    }

    #[Route('/api/v1/admin/page-templates', name: 'content.page_templates.list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse([
            'items' => array_map(static fn (PageTemplateSummary $template): array => $template->toArray(), $this->templates->list()),
        ]);
    }

    #[Route('/api/v1/admin/page-templates', name: 'content.page_templates.create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $payload = $request->toArray();
            $keys = array_keys($payload);
            sort($keys);
            $name = $payload['name'] ?? null;
            $sourceId = $payload['sourcePageId'] ?? null;
            $sourceVersion = $payload['sourceVersion'] ?? null;
            if ($keys !== ['name', 'sourcePageId', 'sourceVersion'] || !is_string($name) || !is_string($sourceId)
                || trim($sourceId) !== $sourceId || !is_int($sourceVersion) || $sourceVersion < 1) {
                throw new \InvalidArgumentException('A template name, source page ID and positive saved revision are required.');
            }

            $template = $this->templates->capture($name, PageId::fromString($sourceId), $sourceVersion);

            return new JsonResponse($template->toArray(), 201);
        } catch (PageNotFound) {
            return new JsonResponse(['error' => 'Page not found.'], 404);
        } catch (PageTemplateNameConflict|PageVersionConflict $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 409);
        } catch (\InvalidArgumentException|JsonException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        }
    }
}
