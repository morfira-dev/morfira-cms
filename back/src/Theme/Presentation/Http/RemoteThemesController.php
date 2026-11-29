<?php

declare(strict_types=1);

namespace Cms\Theme\Presentation\Http;

use Cms\Theme\Application\ManageRemoteThemes;
use Cms\Theme\Application\RemoteThemeCatalogDisabled;
use Cms\Theme\Application\RemoteThemeCatalogUnavailable;
use Cms\Theme\Domain\ThemeInstallationConflict;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class RemoteThemesController
{
    private const MAX_INSTALL_BYTES = 1024;

    public function __construct(private ManageRemoteThemes $themes)
    {
    }

    #[Route('/api/v1/admin/themes/remote', name: 'themes.remote.list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        try {
            $catalog = $this->themes->list();

            return new JsonResponse([
                'configured' => $catalog['configured'],
                'items' => array_map(static fn (array $item): array => [
                    'theme' => $item['theme']->toArray(),
                    'sha256' => $item['sha256'],
                    'state' => $item['state'],
                ], $catalog['items']),
            ], headers: ['Cache-Control' => 'private, no-store']);
        } catch (RemoteThemeCatalogUnavailable) {
            return self::unavailable();
        }
    }

    #[Route('/api/v1/admin/themes/remote', name: 'themes.remote.install', methods: ['POST'])]
    public function install(Request $request): JsonResponse
    {
        $body = stream_get_contents($request->getContent(true), self::MAX_INSTALL_BYTES + 1);
        if ($body === false || strlen($body) > self::MAX_INSTALL_BYTES) {
            return new JsonResponse(['error' => 'The installation request could not be read.'], 422);
        }

        try {
            $payload = json_decode($body, true, 4, JSON_THROW_ON_ERROR);
            if (!is_array($payload) || count($payload) !== 2
                || !is_string($payload['id'] ?? null) || !is_string($payload['sha256'] ?? null)) {
                throw new \InvalidArgumentException('A theme ID and SHA-256 digest are required.');
            }
            $result = $this->themes->install($payload['id'], $payload['sha256']);

            return new JsonResponse($result['theme']->toArray(), $result['created'] ? 201 : 200);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'The installation request must contain valid JSON.'], 422);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        } catch (\OutOfBoundsException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 404);
        } catch (ThemeInstallationConflict $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 409);
        } catch (RemoteThemeCatalogDisabled) {
            return new JsonResponse(['error' => 'The remote theme catalog is disabled.'], 503);
        } catch (RemoteThemeCatalogUnavailable) {
            return self::unavailable();
        }
    }

    private static function unavailable(): JsonResponse
    {
        return new JsonResponse(['error' => 'The remote theme catalog is unavailable.'], 502, ['Cache-Control' => 'private, no-store']);
    }
}
