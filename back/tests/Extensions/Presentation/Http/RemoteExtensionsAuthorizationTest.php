<?php

declare(strict_types=1);

namespace Cms\Tests\Extensions\Presentation\Http;

use Cms\Identity\Infrastructure\Security\SecurityUser;
use Cms\Identity\Infrastructure\Security\SecurityUserProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class RemoteExtensionsAuthorizationTest extends WebTestCase
{
    private const PATH = '/api/v1/admin/extensions/remote';

    /** @return iterable<array{list<string>, int}> */
    public static function users(): iterable
    {
        yield 'editor' => [['ROLE_EDITOR'], 403];
        yield 'owner' => [['ROLE_EDITOR', 'ROLE_OWNER'], 422];
    }

    /** @param list<string> $roles */
    #[DataProvider('users')]
    public function testInstallRequiresOwnerAndCsrf(array $roles, int $expected): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = new SecurityUser('22222222-2222-4222-8222-222222222222', 'owner@example.test', 'unused-test-hash', $roles);
        $provider = $this->createStub(UserProviderInterface::class);
        $provider->method('refreshUser')->willReturn($user);
        $provider->method('supportsClass')->willReturnCallback(static fn (string $class): bool => $class === SecurityUser::class);
        self::getContainer()->set(SecurityUserProvider::class, $provider);
        $client->loginUser($user);

        if ($expected === 403) {
            $client->request('GET', self::PATH);
            self::assertResponseStatusCodeSame(403);
        }
        $client->request('POST', self::PATH, server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(403);
        self::assertJsonStringEqualsJsonString('{"error":"Invalid CSRF token."}', (string) $client->getResponse()->getContent());

        $client->request('GET', '/api/v1/auth/csrf');
        self::assertResponseIsSuccessful();
        $csrf = json_decode((string) $client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($csrf);
        self::assertIsString($csrf['token'] ?? null);
        $client->request('POST', self::PATH, server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $csrf['token'],
        ], content: '{}');
        self::assertResponseStatusCodeSame($expected);
    }

    public function testCatalogRequiresAuthentication(): void
    {
        self::createClient()->request('GET', self::PATH);
        self::assertResponseStatusCodeSame(401);
    }
}
