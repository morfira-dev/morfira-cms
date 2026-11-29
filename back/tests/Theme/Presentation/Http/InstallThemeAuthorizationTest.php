<?php

declare(strict_types=1);

namespace Cms\Tests\Theme\Presentation\Http;

use Cms\Identity\Infrastructure\Security\SecurityUser;
use Cms\Identity\Infrastructure\Security\SecurityUserProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class InstallThemeAuthorizationTest extends WebTestCase
{
    /** @return iterable<array{string, list<string>, int}> */
    public static function roleCases(): iterable
    {
        yield 'local editor' => ['/api/v1/admin/themes/install', ['ROLE_EDITOR'], 403];
        yield 'local owner' => ['/api/v1/admin/themes/install', ['ROLE_OWNER', 'ROLE_EDITOR'], 422];
        yield 'remote editor' => ['/api/v1/admin/themes/remote', ['ROLE_EDITOR'], 403];
        yield 'remote owner' => ['/api/v1/admin/themes/remote', ['ROLE_OWNER', 'ROLE_EDITOR'], 422];
    }

    /** @param list<string> $roles */
    #[DataProvider('roleCases')]
    public function testOnlyOwnersWithCsrfCanReachManifestValidation(string $uri, array $roles, int $status): void
    {
        $client = $this->loginAs($roles);
        $client->request('POST', $uri, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(403);
        self::assertJsonStringEqualsJsonString('{"error":"Invalid CSRF token."}', (string) $client->getResponse()->getContent());

        $client->request('GET', '/api/v1/auth/csrf');
        self::assertResponseIsSuccessful();
        $payload = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertIsString($payload['token'] ?? null);
        $client->request('POST', $uri, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $payload['token'],
        ], content: '{}');
        self::assertResponseStatusCodeSame($status);
    }

    public function testAnonymousRequestsCannotReadTheRemoteCatalog(): void
    {
        self::createClient()->request('GET', '/api/v1/admin/themes/remote');
        self::assertResponseStatusCodeSame(401);
    }

    public function testEditorsCannotReadTheRemoteCatalog(): void
    {
        $this->loginAs(['ROLE_EDITOR'])->request('GET', '/api/v1/admin/themes/remote');
        self::assertResponseStatusCodeSame(403);
    }

    /** @param list<string> $roles */
    private function loginAs(array $roles): KernelBrowser
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = new SecurityUser('11111111-1111-4111-8111-111111111111', 'editor@example.test', 'unused-test-hash', $roles);
        $provider = $this->createStub(UserProviderInterface::class);
        $provider->method('refreshUser')->willReturn($user);
        $provider->method('supportsClass')->willReturnCallback(static fn (string $class): bool => $class === SecurityUser::class);
        self::getContainer()->set(SecurityUserProvider::class, $provider);
        $client->loginUser($user);

        return $client;
    }
}
