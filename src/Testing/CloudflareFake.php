<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Testing;

use Beziworld\Cloudflare\ConnectionConfig;
use Beziworld\Cloudflare\TurnstileClient;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the Cloudflare client.
 *
 * It works at the HTTP layer: it registers canned Cloudflare responses on the
 * application's HTTP client factory for every configured API base URL and for
 * Turnstile Siteverify, so the real client, its envelope handling and its
 * data objects run unchanged while no request leaves the test. Assertions
 * inspect only the requests sent to those hosts.
 */
final class CloudflareFake
{
    public const string ZONE_ID = '023e105f4ecef8ad9ca31a8372d0c353';

    /** @var list<string> */
    private readonly array $baseUrls;

    /**
     * @param list<string> $baseUrls API base URLs of the configured connections.
     */
    public function __construct(private readonly HttpFactory $http, array $baseUrls = [])
    {
        $baseUrls[] = ConnectionConfig::BASE_URL;

        $this->baseUrls = array_values(array_unique(array_map(static fn(string $url): string => rtrim($url, '/'), $baseUrls)));
    }

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by an API path pattern relative to /client/v4, such as "zones/*\/dns_records*",
     *        or by an absolute URL. An array is the "result" member and is wrapped in a success envelope
     *        unless it already contains a "success" key.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses + self::defaults() as $path => $response) {
            $response = is_array($response) ? HttpFactory::response(self::envelope($response)) : $response;

            if (str_starts_with($path, 'https://') || str_starts_with($path, 'http://')) {
                $stubs[$path] = $response;

                continue;
            }

            foreach ($this->baseUrls as $baseUrl) {
                $stubs[$baseUrl . '/' . ltrim($path, '/')] = $response;
            }
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one Cloudflare request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching Cloudflare request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected Cloudflare request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d Cloudflare requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that a cache purge was requested, optionally for the given zone ID and matching the decoded body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertCachePurged(?string $zoneId = null, ?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && preg_match('#/zones/' . ($zoneId === null ? '[^/]+' : preg_quote($zoneId, '#')) . '/purge_cache$#', self::path($request)) === 1
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Asserts that a DNS record was created, optionally matching the decoded request body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertDnsRecordCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && preg_match('#/zones/[^/]+/dns_records$#', self::path($request)) === 1
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Requests sent to Cloudflare, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $hosts = array_map(static fn(string $url): mixed => parse_url($url, PHP_URL_HOST), [...$this->baseUrls, TurnstileClient::SITEVERIFY_URL]);

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(parse_url($request->url(), PHP_URL_HOST), $hosts, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * @return array<string, array<array-key, mixed>|(Closure(Request): mixed)>
     */
    private static function defaults(): array
    {
        $zone = [
            'id' => self::ZONE_ID,
            'name' => 'example.com',
            'status' => 'active',
            'paused' => false,
            'type' => 'full',
            'name_servers' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com'],
            'account' => ['id' => '01a7362d577a6c3019a474fd6f485823', 'name' => 'Example account'],
            'plan' => ['name' => 'Free Website'],
        ];
        $record = ['id' => '372e67954025e0ba6aaa6d586b9e0b59', 'type' => 'A', 'name' => 'www.example.com', 'content' => '198.51.100.4', 'proxied' => true, 'ttl' => 1];

        return [
            TurnstileClient::SITEVERIFY_URL => ['success' => true, 'challenge_ts' => '2026-01-01T00:00:00.000Z', 'hostname' => 'example.com', 'error-codes' => []],
            'user/tokens/verify' => ['id' => 'ed17574386854bf78a67040be0a770b0', 'status' => 'active'],
            'user' => ['id' => '7c5dae5552338874e5053f2534d2767a', 'email' => 'user@example.com'],
            'accounts*' => self::listed([['id' => '01a7362d577a6c3019a474fd6f485823', 'name' => 'Example account']]),
            'ips' => [
                'ipv4_cidrs' => ['173.245.48.0/20', '103.21.244.0/22'],
                'ipv6_cidrs' => ['2400:cb00::/32'],
                'etag' => 'fake',
            ],
            'zones/*/dns_records*' => static fn(Request $request): PromiseInterface => HttpFactory::response(self::envelope(match ($request->method()) {
                'GET' => self::listed([$record]),
                'DELETE' => ['id' => $record['id']],
                default => array_merge($record, array_intersect_key($request->data(), $record)),
            })),
            'zones/*/purge_cache' => ['id' => self::ZONE_ID],
            'zones/*' => $zone,
            'zones*' => static fn(Request $request): PromiseInterface => HttpFactory::response(self::envelope(
                $request->method() === 'GET' ? self::listed([$zone]) : $zone,
            )),
        ];
    }

    /**
     * @param list<array<array-key, mixed>> $rows
     * @return array<string, mixed>
     */
    private static function listed(array $rows): array
    {
        $count = count($rows);

        return [
            'success' => true,
            'errors' => [],
            'messages' => [],
            'result' => $rows,
            'result_info' => ['page' => 1, 'per_page' => 50, 'count' => $count, 'total_count' => $count, 'total_pages' => 1],
        ];
    }

    /**
     * @param array<array-key, mixed> $result
     * @return array<array-key, mixed>
     */
    private static function envelope(array $result): array
    {
        return array_key_exists('success', $result) ? $result : ['success' => true, 'errors' => [], 'messages' => [], 'result' => $result];
    }

    private static function path(Request $request): string
    {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }
}
