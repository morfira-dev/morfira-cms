<?php

declare(strict_types=1);

namespace Cms\Theme\Presentation\Http;

use Cms\Theme\Application\InstallTheme;
use Cms\Theme\Domain\InstalledThemeManifest;
use Cms\Theme\Domain\ThemeInstallationConflict;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class InstallThemeController
{
    private const MAX_BYTES = 16 * 1024;

    public function __construct(private InstallTheme $install)
    {
    }

    #[Route('/api/v1/admin/themes/install', name: 'themes.install', methods: ['POST'])]
    public function __invoke(Request $request): JsonResponse
    {
        $body = stream_get_contents($request->getContent(true), self::MAX_BYTES + 1);
        if ($body === false) {
            return new JsonResponse(['error' => 'Could not read the theme manifest.'], 422);
        }
        if (strlen($body) > self::MAX_BYTES) {
            return new JsonResponse(['error' => 'The theme manifest must not exceed 16 KiB.'], 413);
        }

        try {
            $payload = json_decode($body, true, 8, JSON_THROW_ON_ERROR);
            if (!is_array($payload)) {
                throw new \InvalidArgumentException('The theme manifest must be a JSON object.');
            }
            $result = ($this->install)(InstalledThemeManifest::fromArray($payload));

            return new JsonResponse($result['theme']->toArray(), $result['created'] ? 201 : 200);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'The theme manifest must contain valid JSON.'], 422);
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 422);
        } catch (ThemeInstallationConflict $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], 409);
        }
    }
}
