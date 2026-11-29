<?php

declare(strict_types=1);

namespace Cms\Publishing\Presentation\Http;

use Cms\Content\Domain\PageReviewNotApproved;
use Cms\Content\Domain\PageRevisionNotFound;
use Cms\Publishing\Application\PublishApprovedPageReview;
use Cms\Publishing\Domain\NewerPageRevisionAlreadyPublished;
use Cms\Publishing\Domain\PublishedSlugAlreadyExists;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;

final readonly class PublishApprovedPageReviewController
{
    public function __construct(private PublishApprovedPageReview $publishReview, private Security $security)
    {
    }

    #[Route('/api/v1/admin/page-reviews/{id}/publish', name: 'publishing.page_reviews.publish', methods: ['POST'])]
    public function __invoke(string $id, Request $request): JsonResponse
    {
        if (!$this->security->isGranted('ROLE_OWNER')) {
            return new JsonResponse(['error' => 'Only owners may publish approved page revisions.'], 403);
        }
        if (preg_match('~\A' . Requirement::UUID_V4 . '\z~', $id) !== 1) {
            return new JsonResponse(['error' => 'Page review not found.'], 404);
        }
        if ($request->getContent() !== '') {
            return new JsonResponse(['error' => 'Publishing a page review does not accept a request body.'], 422);
        }

        try {
            return new JsonResponse(($this->publishReview)($id)->toArray());
        } catch (\OutOfBoundsException|PageRevisionNotFound $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 404);
        } catch (PageReviewNotApproved|NewerPageRevisionAlreadyPublished|PublishedSlugAlreadyExists $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 409);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        }
    }
}
