<?php

declare(strict_types=1);

namespace Cms\Shared\Infrastructure;

final readonly class PinnedHttpsCatalog
{
    private const int MAX_BODY_BYTES = 256 * 1024;
    private const int MAX_HEADER_BYTES = 32 * 1024;
    private const int MAX_TRANSFER_MS = 5_000;

    /**
     * @param (\Closure(string): list<string>)|null $resolve
     * @param (\Closure(string, string, int): array{status: int, body: string})|null $fetch
     * @param non-empty-string $userAgent
     */
    public function __construct(
        private ?string $url = null,
        private ?string $sha256 = null,
        private ?\Closure $resolve = null,
        private ?\Closure $fetch = null,
        private string $userAgent = 'Morfira CMS Catalog',
    ) {
    }

    public function configured(): bool
    {
        return ($this->url ?? '') !== '' || ($this->sha256 ?? '') !== '';
    }

    public function read(): string
    {
        $startedAt = hrtime(true);
        if ($this->url === null || $this->url === '' || $this->sha256 === null
            || preg_match('/\A[0-9a-f]{64}\z/i', $this->sha256) !== 1) {
            throw new PinnedHttpsCatalogUnavailable();
        }
        [$url, $host] = self::origin($this->url);
        $addresses = ($this->resolve ?? self::resolveHost(...))($host);
        $pins = self::pins($host, $addresses);
        $remainingMs = self::MAX_TRANSFER_MS - intdiv((int) (hrtime(true) - $startedAt), 1_000_000);
        if ($remainingMs <= 0) {
            throw new PinnedHttpsCatalogUnavailable();
        }
        $response = ($this->fetch ?? $this->fetchOrigin(...))($url, $pins, $remainingMs);
        $body = $response['body'];
        if ($response['status'] !== 200 || strlen($body) > self::MAX_BODY_BYTES
            || !hash_equals(strtolower($this->sha256), hash('sha256', $body))) {
            throw new PinnedHttpsCatalogUnavailable();
        }

        return $body;
    }

    /** @return array{string, string} */
    private static function origin(string $url): array
    {
        $parts = strlen($url) <= 2048 && preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 0 ? parse_url($url) : false;
        if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ($parts['port'] ?? 443) !== 443) {
            throw new PinnedHttpsCatalogUnavailable();
        }

        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '/';
        if (filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            || preg_match('/\.[a-z][a-z0-9-]*\z/', $host) !== 1
            || !str_starts_with($path, '/') || preg_match('/%(?![a-f0-9]{2})/i', $path) === 1
            || preg_match('/[\x00-\x1f\x7f\\\\]/', rawurldecode($path)) !== 0) {
            throw new PinnedHttpsCatalogUnavailable();
        }

        return ['https://' . $host . $path, $host];
    }

    /** @return list<string> */
    private static function resolveHost(string $host): array
    {
        $records = @dns_get_record($host . '.', DNS_A | DNS_AAAA);
        $addresses = [];
        foreach ($records === false ? [] : $records as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;
            if (is_string($address)) {
                $addresses[] = $address;
            }
        }

        return $addresses;
    }

    /** @param list<string> $addresses */
    private static function pins(string $host, array $addresses): string
    {
        $addresses = array_values(array_unique($addresses));
        if ($addresses === [] || count($addresses) > 32) {
            throw new PinnedHttpsCatalogUnavailable();
        }

        $pinned = [];
        foreach ($addresses as $address) {
            $packed = inet_pton($address);
            if ($packed === false || filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false
                || !self::publicUnicast($packed)) {
                throw new PinnedHttpsCatalogUnavailable();
            }
            $pinned[] = strlen($packed) === 4 ? $address : '[' . $address . ']';
        }

        return $host . ':443:' . implode(',', $pinned);
    }

    private static function publicUnicast(string $packed): bool
    {
        if (strlen($packed) === 4) {
            return ord($packed[0]) < 224 && !str_starts_with($packed, "\xc0\x58\x63");
        }

        return (ord($packed[0]) & 0xe0) === 0x20
            && !str_starts_with($packed, "\x20\x02")
            && !str_starts_with($packed, "\x3f\xff")
            && !(str_starts_with($packed, "\x20\x01") && ord($packed[2]) <= 1);
    }

    /** @return array{status: int, body: string} */
    private function fetchOrigin(string $url, string $pins, int $timeoutMs): array
    {
        if (!extension_loaded('curl')) {
            throw new PinnedHttpsCatalogUnavailable();
        }
        $handle = curl_init($url);
        if ($handle === false) {
            throw new PinnedHttpsCatalogUnavailable();
        }

        $body = '';
        $headerBytes = 0;
        $configured = curl_setopt_array($handle, [
            CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_RESOLVE => [$pins],
            CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => $this->userAgent,
            CURLOPT_WRITEFUNCTION => static function (\CurlHandle $handle, string $chunk) use (&$body): int {
                $length = strlen($chunk);
                if (strlen($body) + $length > self::MAX_BODY_BYTES) {
                    return 0;
                }
                $body .= $chunk;

                return $length;
            },
            CURLOPT_HEADERFUNCTION => static function (\CurlHandle $handle, string $line) use (&$headerBytes): int {
                $length = strlen($line);
                $headerBytes += $length;

                return $headerBytes > self::MAX_HEADER_BYTES ? 0 : $length;
            },
        ]);
        if (!$configured || curl_exec($handle) === false) {
            throw new PinnedHttpsCatalogUnavailable();
        }

        return ['status' => (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE), 'body' => $body];
    }
}
