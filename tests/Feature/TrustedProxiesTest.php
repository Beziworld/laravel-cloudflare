<?php

declare(strict_types=1);

use Beziworld\Cloudflare\Http\Middleware\TrustCloudflareProxies;
use Beziworld\Cloudflare\Tests\TestCase;
use Beziworld\Cloudflare\TrustedProxies;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Successful GET /ips response.
 *
 * @return array<string, mixed>
 */
function ipsResponse(): array
{
    return TestCase::ok(['ipv4_cidrs' => ['173.245.48.0/20', '104.16.0.0/13'], 'ipv6_cidrs' => ['2606:4700::/32'], 'etag' => 'e1']);
}

it('fetches the ranges without credentials and caches them', function (): void {
    Http::fake([TestCase::API . '/ips' => Http::response(ipsResponse())]);
    $proxies = app(TrustedProxies::class);

    expect($proxies->ranges())->toBe(['173.245.48.0/20', '104.16.0.0/13', '2606:4700::/32'])
        ->and($proxies->ranges())->toHaveCount(3)
        ->and(Cache::get(TrustedProxies::CACHE_KEY))->toHaveCount(3);

    Http::assertSentCount(1);
    Http::assertSent(fn(ClientRequest $request): bool => ! $request->hasHeader('Authorization'));
});

it('falls back to the last known ranges and then to the bundled snapshot', function (): void {
    Http::fake(fn() => throw new ConnectionException('offline'));
    $proxies = app(TrustedProxies::class);

    expect($proxies->ranges())->toContain('173.245.48.0/20', '2c0f:f248::/32')
        ->and($proxies->ranges())->toHaveCount(count(TrustedProxies::SNAPSHOT_IPV4) + count(TrustedProxies::SNAPSHOT_IPV6));

    Cache::forever(TrustedProxies::LAST_KNOWN_KEY, ['198.51.100.0/24']);

    expect($proxies->ranges())->toBe(['198.51.100.0/24']);
});

it('rejects unsuccessful ip responses on refresh', function (): void {
    Http::fake(['*' => Http::response(['success' => false, 'errors' => [], 'result' => null], 500)]);

    expect(fn() => app(TrustedProxies::class)->refresh())->toThrow(Beziworld\Cloudflare\Exceptions\ApiException::class, 'GET /ips');
});

it('trusts forwarded headers from cloudflare addresses only', function (): void {
    Http::fake(['*' => Http::response(ipsResponse())]);
    $middleware = app(TrustCloudflareProxies::class);

    $fromCloudflare = Request::create('https://example.com/', 'GET', server: ['REMOTE_ADDR' => '104.16.1.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9']);
    $fromElsewhere = Request::create('https://example.com/', 'GET', server: ['REMOTE_ADDR' => '192.0.2.50', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9']);

    $first = $middleware->handle($fromCloudflare, static fn(Request $request): string => (string) $request->ip());
    $second = $middleware->handle($fromElsewhere, static fn(Request $request): string => (string) $request->ip());

    expect($first)->toBe('203.0.113.9')->and($second)->toBe('192.0.2.50');

    Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
});

it('shows and refreshes the cached ranges from the console', function (): void {
    Http::fake(['*' => Http::response(ipsResponse())]);

    $this->artisan('cloudflare:ips', ['--refresh' => true])
        ->expectsOutputToContain('Cached 3 Cloudflare IP ranges.')
        ->expectsOutputToContain('2606:4700::/32')
        ->assertSuccessful();

    TestCase::refake(['*' => Http::response('', 500)]);

    $this->artisan('cloudflare:ips', ['--refresh' => true])->assertFailed();
});

it('purges from the console', function (): void {
    Http::fake(['*' => Http::response(TestCase::ok(['id' => 'p']))]);

    $this->artisan('cloudflare:purge', ['--url' => ['https://example.com/a.css'], '--tag' => ['home']])
        ->expectsOutputToContain('Purged 1 URL(s), 1 tag(s), 0 host(s) and 0 prefix(es).')
        ->assertSuccessful();

    $this->artisan('cloudflare:purge', ['--everything' => true, '--force' => true])
        ->expectsOutputToContain('The whole cache was purged.')
        ->assertSuccessful();

    Http::assertSent(fn(ClientRequest $request): bool => $request->data() === ['purge_everything' => true]);
    Http::assertSent(fn(ClientRequest $request): bool => ($request->data()['files'] ?? null) === ['https://example.com/a.css']);
});

it('asks before purging everything and requires a target', function (): void {
    Http::fake();

    $this->artisan('cloudflare:purge', ['--everything' => true])
        ->expectsConfirmation('Purge every cached file of the zone?', 'no')
        ->assertFailed();

    $this->artisan('cloudflare:purge')->assertExitCode(2);

    Http::assertNothingSent();
});

it('reports purge errors in the console', function (): void {
    Http::fake(['*' => Http::response(TestCase::error(1000, 'Invalid API Token'), 401)]);

    $this->artisan('cloudflare:purge', ['zone' => TestCase::ZONE, '--host' => ['img.example.com']])
        ->expectsOutputToContain('Invalid API Token')
        ->assertFailed();
});
