<?php

declare(strict_types=1);

namespace Cms\Tests\Settings\Presentation\Http;

use Cms\Settings\Application\GetSiteSettings;
use Cms\Settings\Application\UpdateSiteSettings;
use Cms\Settings\Presentation\Http\SiteSettingsController;
use Cms\Tests\Settings\InMemorySiteSettingsRepository;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

final class SiteSettingsControllerTest extends TestCase
{
    #[Test]
    public function it_returns_settings_and_rejects_unexpected_mutation_fields(): void
    {
        $repository = new InMemorySiteSettingsRepository();
        $controller = new SiteSettingsController(new GetSiteSettings($repository), new UpdateSiteSettings($repository));

        self::assertSame(200, $controller->get()->getStatusCode());
        $request = Request::create('/api/v1/admin/settings', 'PUT', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode([
            'siteName' => 'Morfira', 'defaultLocale' => 'en', 'timezone' => 'UTC', 'version' => 1, 'secret' => true,
        ], JSON_THROW_ON_ERROR));
        self::assertSame(422, $controller->update($request)->getStatusCode());
    }

    #[Test]
    public function it_stores_approval_and_preserves_it_when_a_legacy_update_omits_the_field(): void
    {
        $repository = new InMemorySiteSettingsRepository();
        $controller = new SiteSettingsController(new GetSiteSettings($repository), new UpdateSiteSettings($repository));

        self::assertFalse(self::approval($controller->get()));

        $enabled = $controller->update(self::updateRequest(1, ['requirePageApproval' => true]));
        self::assertSame(200, $enabled->getStatusCode());
        self::assertTrue(self::approval($enabled));

        $legacy = $controller->update(self::updateRequest(2, []));
        self::assertSame(200, $legacy->getStatusCode());
        self::assertTrue(self::approval($legacy));

        $stale = $controller->update(self::updateRequest(2, ['requirePageApproval' => false]));
        self::assertSame(409, $stale->getStatusCode());
        self::assertTrue(self::approval($controller->get()));

        $disabled = $controller->update(self::updateRequest(3, ['requirePageApproval' => false]));
        self::assertSame(200, $disabled->getStatusCode());
        self::assertFalse(self::approval($disabled));
    }

    #[Test]
    public function it_rejects_non_boolean_approval_values(): void
    {
        $repository = new InMemorySiteSettingsRepository();
        $controller = new SiteSettingsController(new GetSiteSettings($repository), new UpdateSiteSettings($repository));

        foreach (['false', 1, null, []] as $invalidValue) {
            $response = $controller->update(self::updateRequest(1, ['requirePageApproval' => $invalidValue]));
            self::assertSame(422, $response->getStatusCode());
        }

        self::assertSame(1, $repository->get()->version);
        self::assertFalse($repository->get()->requirePageApproval);
    }

    /** @param array<string, mixed> $fields */
    private static function updateRequest(int $version, array $fields): Request
    {
        $payload = ['siteName' => 'Morfira', 'defaultLocale' => 'en', 'timezone' => 'UTC', 'version' => $version] + $fields;

        return Request::create('/api/v1/admin/settings', 'PUT', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private static function approval(JsonResponse $response): bool
    {
        $payload = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        $approval = $payload['requirePageApproval'] ?? null;
        self::assertIsBool($approval);

        return $approval;
    }
}
