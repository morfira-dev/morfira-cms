<?php

declare(strict_types=1);

namespace Cms\Extensions\Presentation\Http;

use Cms\Extensions\Application\ManageRemoteExtensions;
use Cms\Extensions\Application\RemoteExtensionCatalogDisabled;
use Cms\Extensions\Application\RemoteExtensionCatalogUnavailable;
use Cms\Extensions\Domain\ExtensionInstallationConflict;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class RemoteExtensionsController
{
    private const MAX_INSTALL_BYTES = 1024;

    public function __construct(private ManageRemoteExtensions $extensions)
    {
    }

    #[Route('/api/v1/admin/extensions/remote', name: 'extensions.remote.list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        try {
            $catalog = $this->extensions->list();

            return new JsonResponse([
                'configured' => $catalog['configured'],
                'items' => array_map(static fn (array $item): array => [
                    'extension' => $item['extension']->toArray(),
                    'sha256' => $item['sha256'],
                    'state' => $item['state'],
                ], $catalog['items']),
            ], headers: ['Cache-Control' => 'private, no-store']);
        } catch (RemoteExtensionCatalogUnavailable) {
            return self::unavailable();
        }
    }

    #[Route('/api/v1/admin/extensions/remote', name: 'extensions.remote.install', methods: ['POST'])]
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
                throw new \InvalidArgumentException('An extension ID and SHA-256 digest are required.');
            }
            $result = $this->extensions->install($payload['id'], $payload['sha256']);

            return new JsonResponse($result['extension']->toArray(), $result['created'] ? 201 : 200);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'The installation request must contain valid JSON.'], 422);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        } catch (\OutOfBoundsException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 404);
        } catch (ExtensionInstallationConflict $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 409);
        } catch (RemoteExtensionCatalogDisabled) {
            return new JsonResponse(['error' => 'The remote extension catalog is disabled.'], 503);
        } catch (RemoteExtensionCatalogUnavailable) {
            return self::unavailable();
        }
    }

    private static function unavailable(): JsonResponse
    {
        return new JsonResponse(['error' => 'The remote extension catalog is unavailable.'], 502, ['Cache-Control' => 'private, no-store']);
    }
}
