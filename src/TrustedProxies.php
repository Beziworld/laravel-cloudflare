<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare;

use Beziworld\Cloudflare\Data\IpRanges;
use Beziworld\Cloudflare\Exceptions\ApiException;
use Beziworld\Cloudflare\Support\Values;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Cloudflare edge IP ranges for trusting proxy headers (TrustProxies).
 *
 * Ranges are fetched from the public GET /ips endpoint and cached. When the
 * endpoint cannot be reached, the last successfully fetched list is used,
 * and as a last resort the snapshot bundled with the package, so that a
 * temporary API outage never breaks request handling.
 */
class TrustedProxies
{
    public const string CACHE_KEY = 'beziworld-cloudflare:ip-ranges';

    public const string LAST_KNOWN_KEY = 'beziworld-cloudflare:ip-ranges:last-known';

    /**
     * Ranges published by Cloudflare at the time of the release (etag 38f79d050aa027e3be3865e495dcc9bc).
     */
    public const array SNAPSHOT_IPV4 = [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
        '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
        '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    ];

    public const array SNAPSHOT_IPV6 = [
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
        '2a06:98c0::/29', '2c0f:f248::/32',
    ];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Cache $cache,
        private readonly int $ttl = 86400,
        private readonly string $url = ConnectionConfig::BASE_URL . '/ips',
    ) {}

    /**
     * IPv4 and IPv6 ranges, from the cache when available.
     *
     * @return list<string>
     */
    public function ranges(): array
    {
        $cached = $this->cache->get(self::CACHE_KEY);

        if (is_array($cached) && $cached !== []) {
            return array_values(array_filter($cached, is_string(...)));
        }

        try {
            return $this->refresh()->all();
        } catch (ApiException) {
            return $this->fallback();
        }
    }

    /**
     * Fetches the ranges from Cloudflare and stores them in the cache.
     *
     * @throws ApiException When the endpoint cannot be reached or returns no ranges.
     */
    public function refresh(): IpRanges
    {
        try {
            $response = $this->http->createPendingRequest()->acceptJson()->timeout(10)->get($this->url);
        } catch (ConnectionException $exception) {
            throw ApiException::transport('GET /ips', $exception);
        }

        $payload = $response->json();
        $result = is_array($payload) && is_array($payload['result'] ?? null) ? $payload['result'] : [];
        $ranges = IpRanges::fromArray($result);

        if ($response->failed() || $ranges->ipv4 === [] || ($payload['success'] ?? false) !== true) {
            throw ApiException::unexpectedResponse('GET /ips', $response->status());
        }

        $this->cache->put(self::CACHE_KEY, $ranges->all(), $this->ttl);
        $this->cache->forever(self::LAST_KNOWN_KEY, $ranges->all());

        return $ranges;
    }

    public function forget(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }

    /**
     * @return list<string>
     */
    private function fallback(): array
    {
        $lastKnown = Values::strings(['ranges' => $this->cache->get(self::LAST_KNOWN_KEY)], 'ranges');

        return $lastKnown !== [] ? $lastKnown : [...self::SNAPSHOT_IPV4, ...self::SNAPSHOT_IPV6];
    }
}
