<?php

declare(strict_types=1);

namespace Cms\Publishing\Presentation\Http;

use Cms\Content\Domain\PageReviewNotApproved;
use Cms\Content\Domain\PageRevisionNotFound;
use Cms\Publishing\Application\PlanApprovedPageReviewPublication;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Exception\JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final readonly class ScheduleApprovedPageReviewController
{
    public function __construct(private PlanApprovedPageReviewPublication $planReview, private Security $security)
    {
    }

    #[Route('/api/v1/admin/page-reviews/{id}/schedule', name: 'publishing.page_reviews.schedule', methods: ['PUT'])]
    public function __invoke(string $id, Request $request): JsonResponse
    {
        if (!$this->security->isGranted('ROLE_OWNER')) {
            return new JsonResponse(['error' => 'Only owners may schedule approved page revisions.'], 403);
        }
        if (preg_match('~\A' . Requirement::UUID_V4 . '\z~', $id) !== 1) {
            return new JsonResponse(['error' => 'Page review not found.'], 404);
        }

        try {
            $payload = $request->toArray();
            if (array_keys($payload) !== ['scheduledAt'] || !is_string($payload['scheduledAt'])) {
                throw new \InvalidArgumentException('An RFC 3339 scheduledAt is required.');
            }

            $scheduledAt = PublicationScheduleDate::parse($payload['scheduledAt']);

            return new JsonResponse(($this->planReview)($id, $scheduledAt)->toArray());
        } catch (\OutOfBoundsException|PageRevisionNotFound $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 404);
        } catch (PageReviewNotApproved $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 409);
        } catch (\InvalidArgumentException|JsonException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        }
    }
}
