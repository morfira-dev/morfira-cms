<?php

declare(strict_types=1);

namespace Cms\Publishing\Presentation\Http;

use Cms\Publishing\Application\ListPagePublicationSchedules;
use Cms\Publishing\Domain\PublicationScheduleStatus;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class PagePublicationSchedulesController
{
    public function __construct(private ListPagePublicationSchedules $schedules)
    {
    }

    #[Route('/api/v1/admin/page-publication-schedules', name: 'publishing.pages.schedules.list', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $query = $request->query->all();
        $limit = filter_var($query['limit'] ?? 25, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
        $offset = filter_var($query['offset'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $requestedStatus = $query['status'] ?? null;
        $status = is_string($requestedStatus) ? PublicationScheduleStatus::tryFrom($requestedStatus) : null;

        if (array_diff_key($query, ['limit' => true, 'offset' => true, 'status' => true]) !== []
            || !is_int($limit) || !is_int($offset) || ($requestedStatus !== null && $status === null)) {
            return new JsonResponse(['error' => 'Invalid schedule filters or pagination.'], 422);
        }

        return new JsonResponse(($this->schedules)($status, $limit, $offset));
    }
}
