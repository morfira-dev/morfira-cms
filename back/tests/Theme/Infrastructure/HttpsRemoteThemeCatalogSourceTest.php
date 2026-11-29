<?php

declare(strict_types=1);

namespace Cms\Tests\Theme\Infrastructure;

use Cms\Theme\Application\RemoteThemeCatalogUnavailable;
use Cms\Theme\Infrastructure\HttpsRemoteThemeCatalogSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HttpsRemoteThemeCatalogSourceTest extends TestCase
{
    private const URL = 'https://catalog.example.test/themes/catalog.json';
    private const PUBLIC_IPV4 = '93.184.216.34';
    private const PUBLIC_IPV6 = '2606:2800:220:1:248:1893:25c8:1946';

    public function testCatalogIsDisabledOnlyWhenNeitherSettingIsPresent(): void
    {
        self::assertFalse((new HttpsRemoteThemeCatalogSource(null, null))->configured());
        self::assertFalse((new HttpsRemoteThemeCatalogSource('', ''))->configured());
        self::assertTrue((new HttpsRemoteThemeCatalogSource(self::URL, null))->configured());
        self::assertTrue((new HttpsRemoteThemeCatalogSource(null, str_repeat('0', 64)))->configured());
    }

    #[DataProvider('invalidConfiguration')]
    public function testInvalidConfigurationFailsBeforeResolution(?string $url, ?string $sha): void
    {
        $source = new HttpsRemoteThemeCatalogSource(
            $url,
            $sha,
            static fn (): never => self::fail('Invalid configuration must not perform DNS resolution.'),
        );

        $this->expectException(RemoteThemeCatalogUnavailable::class);
        $this->expectExceptionMessage('The remote theme catalog is unavailable.');
        $source->read();
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function invalidConfiguration(): iterable
    {
        $digest = str_repeat('0', 64);
        yield 'url only' => [self::URL, null];
        yield 'digest only' => [null, $digest];
        yield 'invalid digest' => [self::URL, 'not-hex'];
        yield 'non-HTTPS' => ['http://catalog.example.test/catalog.json', $digest];
        yield 'non-default port' => ['https://catalog.example.test:9443/catalog.json', $digest];
        yield 'credentials' => ['https://operator:secret@catalog.example.test/catalog.json', $digest];
        yield 'query' => [self::URL . '?token=private', $digest];
        yield 'empty fragment' => [self::URL . '#', $digest];
        yield 'IPv4 literal' => ['https://93.184.216.34/catalog.json', $digest];
        yield 'IPv6 literal' => ['https://[2606:2800:220:1:248:1893:25c8:1946]/catalog.json', $digest];
        yield 'single-label host' => ['https://localhost/catalog.json', $digest];
        yield 'path separator' => ['https://catalog.example.test\\catalog.json', $digest];
        yield 'path control byte' => [self::URL . '%00', $digest];
    }

    public function testCanonicalOriginPinsAllApprovedAddressesAndChecksTheExactBodyDigest(): void
    {
        $body = "{\n  \"themes\": []\n}\n";
        $source = new HttpsRemoteThemeCatalogSource(
            'HTTPS://CATALOG.EXAMPLE.TEST:443/themes/catalog.json',
            strtoupper(hash('sha256', $body)),
            static function (string $host): array {
                self::assertSame('catalog.example.test', $host);

                return [self::PUBLIC_IPV4, self::PUBLIC_IPV6, self::PUBLIC_IPV4];
            },
            static function (string $url, string $pins, int $timeoutMs) use ($body): array {
                self::assertSame(self::URL, $url);
                self::assertSame('catalog.example.test:443:' . self::PUBLIC_IPV4 . ',[' . self::PUBLIC_IPV6 . ']', $pins);
                self::assertGreaterThan(0, $timeoutMs);
                self::assertLessThanOrEqual(5_000, $timeoutMs);

                return ['status' => 200, 'body' => $body];
            },
        );

        self::assertSame($body, $source->read());
    }

    #[DataProvider('unsafeAddresses')]
    public function testNonPublicOrEmptyDnsAnswersNeverStartATransfer(?string $unsafeIp): void
    {
        $source = new HttpsRemoteThemeCatalogSource(
            self::URL,
            str_repeat('0', 64),
            static fn (): array => $unsafeIp === null ? [] : [self::PUBLIC_IPV4, $unsafeIp],
            static fn (): never => self::fail('A DNS answer with any unsafe address must not be used.'),
        );

        $this->expectException(RemoteThemeCatalogUnavailable::class);
        $source->read();
    }

    /** @return iterable<string, array{?string}> */
    public static function unsafeAddresses(): iterable
    {
        yield 'empty answer' => [null];
        yield 'private IPv4' => ['10.0.0.1'];
        yield 'loopback IPv4' => ['127.0.0.1'];
        yield 'link-local IPv4' => ['169.254.169.254'];
        yield 'multicast IPv4' => ['239.255.255.250'];
        yield 'IPv4 relay' => ['192.88.99.1'];
        yield 'unique local IPv6' => ['fd00::1'];
        yield 'IPv4-mapped IPv6' => ['::ffff:127.0.0.1'];
        yield 'IPv6 transition' => ['2002:7f00:1::1'];
        yield 'multicast IPv6' => ['ff02::1'];
    }

    #[DataProvider('rejectedResponses')]
    public function testRejectsRedirectsIntegrityFailuresAndOversizedBodies(string $body, int $status, string $expectedBody): void
    {
        $source = new HttpsRemoteThemeCatalogSource(
            self::URL,
            hash('sha256', $expectedBody),
            static fn (): array => [self::PUBLIC_IPV4],
            static fn (): array => ['status' => $status, 'body' => $body],
        );

        $this->expectException(RemoteThemeCatalogUnavailable::class);
        $this->expectExceptionMessage('The remote theme catalog is unavailable.');
        $source->read();
    }

    /** @return iterable<string, array{string, int, string}> */
    public static function rejectedResponses(): iterable
    {
        yield 'redirect' => ['{}', 302, '{}'];
        yield 'HTTP failure' => ['private origin error', 500, 'private origin error'];
        yield 'different bytes' => ["{}\n", 200, '{}'];
        $oversize = str_repeat(' ', 256 * 1024 + 1);
        yield 'oversize with exact digest' => [$oversize, 200, $oversize];
    }
}
