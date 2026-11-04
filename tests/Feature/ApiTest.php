<?php

declare(strict_types=1);

use Beziworld\Cloudflare\Data\DnsRecord;
use Beziworld\Cloudflare\Exceptions\ApiException;
use Beziworld\Cloudflare\Exceptions\AuthenticationException;
use Beziworld\Cloudflare\Exceptions\InvalidConfiguration;
use Beziworld\Cloudflare\Exceptions\RateLimitException;
use Beziworld\Cloudflare\Facades\Cloudflare;
use Beziworld\Cloudflare\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

const DNS_URL = TestCase::API . '/zones/' . TestCase::ZONE . '/dns_records';

it('sends the bearer token and returns the result', function (): void {
    Http::fake([TestCase::API . '/user/tokens/verify' => Http::response(TestCase::ok(['id' => 'tok', 'status' => 'active']))]);

    expect(Cloudflare::verifyToken())->toBe(['id' => 'tok', 'status' => 'active']);

    Http::assertSent(fn(Request $request): bool => $request->url() === TestCase::API . '/user/tokens/verify'
        && $request->hasHeader('Authorization', 'Bearer CFTOKEN')
        && $request->hasHeader('Accept', 'application/json'));
});

it('sends the global api key headers on legacy connections', function (): void {
    Http::fake(['*' => Http::response(TestCase::ok([]))]);

    Cloudflare::connection('legacy')->zones()->list();

    Http::assertSent(fn(Request $request): bool => $request->hasHeader('X-Auth-Email', 'admin@example.com')
        && $request->hasHeader('X-Auth-Key', 'GLOBALKEY')
        && ! $request->hasHeader('Authorization'));
});

it('maps rejected credentials to an authentication exception without retrying', function (int $status, int $code, string $message): void {
    Http::fake(['*' => Http::response(TestCase::error($code, $message), $status)]);

    try {
        Cloudflare::zones()->list();
        test()->fail('Expected exception was not thrown.');
    } catch (AuthenticationException $exception) {
        expect($exception->getMessage())->toContain($message . ' (' . $code . ')')
            ->and($exception->hasErrorCode($code))->toBeTrue();
    }

    Http::assertSentCount(1);
})->with([
    'invalid token' => [401, 1000, 'Invalid API Token'],
    'invalid global key' => [403, 9103, 'Unknown X-Auth-Key or X-Auth-Email'],
    'malformed header' => [400, 6003, 'Invalid request headers'],
]);

it('includes the error chain in the message', function (): void {
    Http::fake(['*' => Http::response(['success' => false, 'errors' => [['code' => 6003, 'message' => 'Invalid request headers', 'error_chain' => [['code' => 6111, 'message' => 'Invalid format for Authorization header']]]], 'messages' => [], 'result' => null], 400)]);

    expect(fn() => Cloudflare::verifyToken())->toThrow(AuthenticationException::class, 'Invalid request headers: Invalid format for Authorization header (6003)');
});

it('raises api errors with codes', function (): void {
    Http::fake(['*' => Http::response(TestCase::error(81057, 'Record already exists.'), 400)]);

    try {
        Cloudflare::dns()->add(null, 'A', 'www', '192.0.2.1');
        test()->fail('Expected exception was not thrown.');
    } catch (ApiException $exception) {
        expect($exception->getMessage())->toBe('Cloudflare POST /zones/' . TestCase::ZONE . '/dns_records failed: Record already exists. (81057)')
            ->and($exception->hasErrorCode(81057))->toBeTrue()
            ->and($exception->httpStatus())->toBe(400)
            ->and($exception->getCode())->toBe(81057);
    }

    Http::assertSentCount(1);
});

it('treats success false with http 200 as an error', function (): void {
    Http::fake(['*' => Http::response(TestCase::error(1004, 'DNS Validation Error'))]);

    expect(fn() => Cloudflare::dns()->patch(null, 'rec', ['content' => 'x']))->toThrow(ApiException::class, 'DNS Validation Error (1004)');
});

it('reports rate limits with retry-after and does not retry', function (): void {
    Http::fake(['*' => Http::response(TestCase::error(971, 'Please wait and consider throttling your request speed'), 429, ['Retry-After' => '42'])]);

    try {
        Cloudflare::cache()->purgeEverything();
        test()->fail('Expected exception was not thrown.');
    } catch (RateLimitException $exception) {
        expect($exception->retryAfter())->toBe(42)->and($exception->httpStatus())->toBe(429);
    }

    Http::assertSentCount(1);
});

it('wraps transport errors and non json responses', function (): void {
    Http::fake(fn() => throw new ConnectionException('Could not resolve host'));

    expect(fn() => Cloudflare::zones()->find())->toThrow(ApiException::class, 'Could not connect to Cloudflare for GET /zones/' . TestCase::ZONE . ': Could not resolve host');

    TestCase::refake(['*' => Http::response('<html>502 Bad Gateway</html>', 502)]);

    expect(fn() => Cloudflare::zones()->find())->toThrow(ApiException::class, 'unexpected response (HTTP 502)');
});

it('fetches every page of list endpoints', function (): void {
    Http::fake([DNS_URL . '*' => Http::sequence()
        ->push(TestCase::ok([['id' => '1', 'type' => 'A', 'name' => 'a.example.com', 'content' => '192.0.2.1']], ['page' => 1, 'per_page' => 1, 'total_pages' => 2, 'count' => 1, 'total_count' => 2]))
        ->push(TestCase::ok([['id' => '2', 'type' => 'A', 'name' => 'b.example.com', 'content' => '192.0.2.2']], ['page' => 2, 'per_page' => 1, 'total_pages' => 2, 'count' => 1, 'total_count' => 2]))]);

    $records = Cloudflare::dns()->list(null, ['type' => 'A']);

    expect(array_map(static fn(DnsRecord $record): ?string => $record->id, $records))->toBe(['1', '2']);

    Http::assertSent(fn(Request $request): bool => $request->url() === DNS_URL . '?page=2&per_page=100&type=A');
    Http::assertSentCount(2);
});

it('resolves zone names to ids once', function (): void {
    Http::fake([
        TestCase::API . '/zones?name=example.org*' => Http::response(TestCase::ok([['id' => 'abcdefabcdefabcdefabcdefabcdef12', 'name' => 'example.org']])),
        TestCase::API . '/zones/abcdefabcdefabcdefabcdefabcdef12/purge_cache' => Http::response(TestCase::ok(['id' => 'abc'])),
    ]);

    $cache = Cloudflare::cache();
    $cache->purgeUrls('Example.org', ['https://example.org/a.css']);
    $cache->purgeTags('example.org', ['product-1']);

    Http::assertSentCount(3);
});

it('fails for unknown zone names and missing zones', function (): void {
    Http::fake(['*' => Http::response(TestCase::ok([]))]);

    expect(fn() => Cloudflare::dns()->list('nope.example'))->toThrow(InvalidConfiguration::class, 'zone "nope.example" was not found')
        ->and(fn() => Cloudflare::connection('legacy')->dns()->list())->toThrow(InvalidConfiguration::class, 'has no "zone_id"');
});

it('lists, creates and deletes zones', function (): void {
    Http::fake([
        TestCase::API . '/zones?*' => Http::response(TestCase::ok([['id' => TestCase::ZONE, 'name' => 'example.com', 'status' => 'active']], ['page' => 1, 'total_pages' => 1])),
        TestCase::API . '/zones' => Http::response(TestCase::ok(['id' => 'new', 'name' => 'shop.com', 'status' => 'pending', 'name_servers' => ['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com']])),
        TestCase::API . '/zones/*' => Http::response(TestCase::ok(['id' => TestCase::ZONE])),
    ]);

    expect(Cloudflare::zones()->list()[0]->name)->toBe('example.com');

    $zone = Cloudflare::zones()->create('Shop.com');

    expect($zone->nameServers)->toBe(['ada.ns.cloudflare.com', 'bob.ns.cloudflare.com']);

    Cloudflare::zones()->delete(TestCase::ZONE);

    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST'
        && $request->data() === ['name' => 'shop.com', 'account' => ['id' => TestCase::ACCOUNT], 'type' => 'full', 'jump_start' => false]);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && $request->url() === TestCase::API . '/zones/' . TestCase::ZONE);
});

it('requires an account id to create zones', function (): void {
    expect(fn() => Cloudflare::connection('legacy')->zones()->create('shop.com'))->toThrow(InvalidConfiguration::class, 'has no "account_id"');
});

it('reads and updates zone settings', function (): void {
    Http::fake([
        TestCase::API . '/zones/' . TestCase::ZONE . '/settings' => Http::response(TestCase::ok([['id' => 'ssl', 'value' => 'full'], ['id' => 'always_use_https', 'value' => 'on']])),
        TestCase::API . '/zones/' . TestCase::ZONE . '/settings/*' => Http::response(TestCase::ok(['id' => 'ssl', 'value' => 'strict'])),
    ]);

    expect(Cloudflare::zones()->settings())->toBe(['ssl' => 'full', 'always_use_https' => 'on']);

    Cloudflare::ssl()->setMode(null, 'strict');
    Cloudflare::ssl()->alwaysUseHttps();
    Cloudflare::zones()->developmentMode(enabled: false);

    Http::assertSent(fn(Request $request): bool => $request->method() === 'PATCH' && str_ends_with($request->url(), '/settings/ssl') && $request->data() === ['value' => 'strict']);
    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), '/settings/always_use_https') && ($request->data()['value'] ?? null) === 'on');
    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), '/settings/development_mode') && ($request->data()['value'] ?? null) === 'off');
});

it('rejects unknown ssl modes', function (): void {
    expect(fn() => Cloudflare::ssl()->setMode(null, 'full_strict'))->toThrow(InvalidArgumentException::class);
});

it('creates, replaces, patches and deletes dns records', function (): void {
    Http::fake([DNS_URL . '*' => Http::response(TestCase::ok(['id' => 'rec1', 'type' => 'A', 'name' => 'www.example.com', 'content' => '192.0.2.1', 'proxied' => true, 'ttl' => 1]))]);

    $record = Cloudflare::dns()->add(null, 'a', 'www', '192.0.2.1', proxied: true, comment: 'web');
    Cloudflare::dns()->update(null, 'rec1', new DnsRecord('A', 'www', '192.0.2.2', 300, false));
    Cloudflare::dns()->patch(null, 'rec1', ['proxied' => false]);
    Cloudflare::dns()->delete(null, 'rec1');

    expect($record->id)->toBe('rec1')->and($record->proxied)->toBeTrue();

    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST' && $request->url() === DNS_URL
        && $request->data() === ['type' => 'A', 'name' => 'www', 'content' => '192.0.2.1', 'ttl' => 1, 'proxied' => true, 'comment' => 'web']);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'PUT' && ($request->data()['ttl'] ?? null) === 300 && ($request->data()['proxied'] ?? null) === false);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'PATCH' && $request->data() === ['proxied' => false]);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && $request->url() === DNS_URL . '/rec1');
});

it('sends dns batches', function (): void {
    Http::fake(['*' => Http::response(TestCase::ok(['posts' => [], 'deletes' => [['id' => 'old']]]))]);

    Cloudflare::dns()->batch(null, posts: [new DnsRecord('TXT', '_acme-challenge', 'token')], deletes: ['old']);

    Http::assertSent(fn(Request $request): bool => $request->url() === DNS_URL . '/batch'
        && $request->data() === ['deletes' => [['id' => 'old']], 'posts' => [['type' => 'TXT', 'name' => '_acme-challenge', 'content' => 'token', 'ttl' => 1]]]);
});

it('exports and imports bind zone files', function (): void {
    Http::fake([
        DNS_URL . '/export' => Http::response("example.com.\t3600\tIN\tA\t192.0.2.1\n", 200, ['Content-Type' => 'text/plain']),
        DNS_URL . '/import' => Http::response(TestCase::ok(['recs_added' => 1, 'total_records_parsed' => 1])),
    ]);

    expect(Cloudflare::dns()->export())->toContain("IN\tA\t192.0.2.1")
        ->and(Cloudflare::dns()->import(null, 'www 300 IN A 192.0.2.5', proxied: true))->toBe(['recs_added' => 1, 'total_records_parsed' => 1]);

    Http::assertSent(fn(Request $request): bool => $request->url() === DNS_URL . '/import'
        && $request->isMultipart()
        && str_contains($request->body(), 'www 300 IN A 192.0.2.5')
        && str_contains($request->body(), 'name="proxied"'));
});

it('purges the cache by everything, urls in chunks, hosts and prefixes', function (): void {
    Http::fake(['*' => Http::response(TestCase::ok(['id' => 'purge']))]);
    $urls = array_map(static fn(int $i): string => 'https://example.com/p/' . $i, range(1, 31));

    Cloudflare::cache()->purgeEverything();
    Cloudflare::cache()->purgeUrls(null, $urls);
    Cloudflare::cache()->purgeHosts(null, ['img.example.com']);
    Cloudflare::cache()->purgePrefixes(null, ['example.com/blog/']);

    Http::assertSentCount(5);
    Http::assertSent(fn(Request $request): bool => $request->data() === ['purge_everything' => true]);
    Http::assertSent(fn(Request $request): bool => count($request->data()['files'] ?? []) === 30);
    Http::assertSent(fn(Request $request): bool => ($request->data()['files'] ?? null) === ['https://example.com/p/31']);
    Http::assertSent(fn(Request $request): bool => ($request->data()['hosts'] ?? null) === ['img.example.com']);
    Http::assertSent(fn(Request $request): bool => ($request->data()['prefixes'] ?? null) === ['example.com/blog/']);
});

it('stops purging chunks after the first failure', function (): void {
    Http::fake(['*' => Http::response(TestCase::error(1134, 'Too many files'), 400)]);

    expect(fn() => Cloudflare::cache()->purgeUrls(null, array_map(static fn(int $i): string => 'https://example.com/' . $i, range(1, 70))))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('adds waf custom rules to an existing entry point', function (): void {
    $base = TestCase::API . '/zones/' . TestCase::ZONE . '/rulesets';
    Http::fake([
        $base . '/phases/http_request_firewall_custom/entrypoint' => Http::response(TestCase::ok(['id' => 'rs1', 'rules' => [['id' => 'r0']]])),
        $base . '/rs1/rules' => Http::response(TestCase::ok(['id' => 'rs1', 'rules' => [['id' => 'r0'], ['id' => 'r1']]])),
    ]);

    $ruleset = Cloudflare::rulesets()->addCustomRule(null, '(http.request.uri.path contains "/wp-login.php")', 'block', 'Block WordPress login probes');

    expect($ruleset['rules'] ?? [])->toHaveCount(2);

    Http::assertSent(fn(Request $request): bool => $request->method() === 'POST' && $request->url() === $base . '/rs1/rules'
        && $request->data() === ['expression' => '(http.request.uri.path contains "/wp-login.php")', 'action' => 'block', 'description' => 'Block WordPress login probes']);
});

it('creates the entry point when the phase has no ruleset', function (): void {
    $entrypoint = TestCase::API . '/zones/' . TestCase::ZONE . '/rulesets/phases/http_request_firewall_custom/entrypoint';
    Http::fake([$entrypoint => Http::sequence()
        ->push(TestCase::error(10003, 'could not find entrypoint ruleset in the http_request_firewall_custom phase'), 404)
        ->push(TestCase::ok(['id' => 'rs-new', 'rules' => [['id' => 'r1']]]))]);

    Cloudflare::rulesets()->addCustomRule(null, '(ip.src.country eq "XX")', 'managed_challenge');

    Http::assertSent(fn(Request $request): bool => $request->method() === 'PUT' && $request->data() === ['rules' => [['expression' => '(ip.src.country eq "XX")', 'action' => 'managed_challenge']]]);
});

it('manages ip access rules for zones and accounts', function (): void {
    Http::fake([
        TestCase::API . '/zones/' . TestCase::ZONE . '/firewall/access_rules/rules' => Http::response(TestCase::ok(['id' => 'ar1'])),
        TestCase::API . '/accounts/' . TestCase::ACCOUNT . '/firewall/access_rules/rules/ar9' => Http::response(TestCase::ok(['id' => 'ar9'])),
    ]);

    Cloudflare::accessRules()->block('198.51.100.0/24', 'Abuse');
    Cloudflare::accessRules()->allow('203.0.113.7', 'Office');
    Cloudflare::using(['token' => 'T', 'account_id' => TestCase::ACCOUNT])->accessRules()->delete('ar9');

    Http::assertSent(fn(Request $request): bool => $request->data() === ['mode' => 'block', 'configuration' => ['target' => 'ip_range', 'value' => '198.51.100.0/24'], 'notes' => 'Abuse']);
    Http::assertSent(fn(Request $request): bool => ($request->data()['mode'] ?? null) === 'whitelist' && ($request->data()['configuration']['target'] ?? null) === 'ip');
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && str_contains($request->url(), '/accounts/' . TestCase::ACCOUNT . '/'));
});

it('manages worker routes and page rules', function (): void {
    Http::fake(['*' => Http::response(TestCase::ok(['id' => 'x']))]);

    Cloudflare::workerRoutes()->create(null, 'example.com/api/*', 'api-worker');
    Cloudflare::pageRules()->create(null, 'example.com/admin*', [['id' => 'cache_level', 'value' => 'bypass']]);

    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), '/workers/routes') && $request->data() === ['pattern' => 'example.com/api/*', 'script' => 'api-worker']);
    Http::assertSent(fn(Request $request): bool => str_ends_with($request->url(), '/pagerules')
        && ($request->data()['targets'][0]['constraint']['value'] ?? null) === 'example.com/admin*');
});

it('reads edge certificate packs and universal ssl', function (): void {
    Http::fake([
        TestCase::API . '/zones/' . TestCase::ZONE . '/ssl/certificate_packs*' => Http::response(TestCase::ok([['id' => 'pack', 'type' => 'universal', 'status' => 'active']])),
        TestCase::API . '/zones/' . TestCase::ZONE . '/ssl/universal/settings' => Http::response(TestCase::ok(['enabled' => true])),
    ]);

    expect(Cloudflare::ssl()->certificatePacks()[0]['type'] ?? null)->toBe('universal')
        ->and(Cloudflare::ssl()->universalEnabled())->toBeTrue();
});

it('lists the cloudflare ip ranges and calls any endpoint', function (): void {
    Http::fake([
        TestCase::API . '/ips' => Http::response(TestCase::ok(['ipv4_cidrs' => ['173.245.48.0/20'], 'ipv6_cidrs' => ['2400:cb00::/32'], 'etag' => 'e1'])),
        TestCase::API . '/zones/' . TestCase::ZONE . '/analytics/latency*' => Http::response(TestCase::ok(['x' => 1], ['page' => 1])),
    ]);

    expect(Cloudflare::ips()->ipv6)->toBe(['2400:cb00::/32'])
        ->and(Cloudflare::api('GET', '/client/v4/zones/' . TestCase::ZONE . '/analytics/latency', ['bins' => 10]))->toBe(['x' => 1])
        ->and(Cloudflare::request('GET', 'zones/' . TestCase::ZONE . '/analytics/latency')['result_info'] ?? null)->toBe(['page' => 1]);
});

it('builds runtime clients and lists connections', function (): void {
    config()->set('cloudflare.timeout', 12);

    $client = Cloudflare::using(['token' => 'RUNTIME', 'zone_id' => 'f' . str_repeat('0', 31)]);

    expect($client->connection()->config()->timeout)->toBe(12)
        ->and(Cloudflare::connectionNames())->toBe(['default', 'legacy'])
        ->and(fn() => Cloudflare::connection('missing'))->toThrow(InvalidConfiguration::class, '"missing"');
});
