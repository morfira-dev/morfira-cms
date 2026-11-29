<?php

declare(strict_types=1);

namespace Cms\Publishing\Presentation\Http;

use Cms\Content\Domain\PageId;
use Cms\Publishing\Application\ListPagePublicationHistory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class PagePublicationHistoryController
{
    public function __construct(private ListPagePublicationHistory $history)
    {
    }

    #[Route('/api/v1/admin/pages/{id}/publication-history', name: 'publishing.pages.history', methods: ['GET'])]
    public function __invoke(string $id, Request $request): JsonResponse
    {
        $query = $request->query->all();
        $limit = filter_var($query['limit'] ?? 25, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $offset = filter_var($query['offset'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if (array_diff_key($query, ['limit' => true, 'offset' => true]) !== [] || !is_int($limit) || !is_int($offset)) {
            return new JsonResponse(['error' => 'Invalid publication history pagination.'], 422);
        }

        try {
            $pageId = PageId::fromString($id);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        }

        return new JsonResponse(($this->history)($pageId, $limit, $offset));
    }
}
