<?php

declare(strict_types=1);

namespace Cms\Tests\Extensions\Infrastructure;

use Cms\Extensions\Application\RemoteExtensionCatalogUnavailable;
use Cms\Extensions\Infrastructure\HttpsRemoteExtensionCatalogSource;
use PHPUnit\Framework\TestCase;

final class HttpsRemoteExtensionCatalogSourceTest extends TestCase
{
    private const URL = 'https://catalog.example.test/extensions.json';

    public function testReadsOnlyThePinnedResponseAndPreservesItsBytes(): void
    {
        $body = "{\n    \"formatVersion\": 1, \"items\": []\n}\n";
        $source = new HttpsRemoteExtensionCatalogSource(
            self::URL,
            strtoupper(hash('sha256', $body)),
            static fn (): array => ['93.184.216.34'],
            static function (string $url, string $pins, int $timeoutMs) use ($body): array {
                self::assertSame(self::URL, $url);
                self::assertSame('catalog.example.test:443:93.184.216.34', $pins);
                self::assertGreaterThan(0, $timeoutMs);
                self::assertLessThanOrEqual(5_000, $timeoutMs);

                return ['status' => 200, 'body' => $body];
            },
        );

        self::assertTrue($source->configured());
        self::assertSame($body, $source->read());
        self::assertFalse((new HttpsRemoteExtensionCatalogSource('', ''))->configured());
    }

    public function testTransportFailureBecomesTheExtensionCatalogError(): void
    {
        $source = new HttpsRemoteExtensionCatalogSource(
            self::URL,
            hash('sha256', '{}'),
            static fn (): array => ['93.184.216.34', '127.0.0.1'],
            static fn (): never => self::fail('A non-public DNS answer must stop the transfer.'),
        );

        $this->expectException(RemoteExtensionCatalogUnavailable::class);
        $this->expectExceptionMessage('The remote extension catalog is unavailable.');
        $source->read();
    }
}
