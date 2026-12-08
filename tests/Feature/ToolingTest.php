<?php

declare(strict_types=1);

use Beziworld\Cloudflare\CloudflareManager;
use Beziworld\Cloudflare\Exceptions\ApiException;
use Beziworld\Cloudflare\Exceptions\AuthenticationException;
use Beziworld\Cloudflare\Facades\Cloudflare;
use Beziworld\Cloudflare\Facades\Turnstile;
use Beziworld\Cloudflare\Support\HttpLogger;
use Beziworld\Cloudflare\Support\RetryPolicy;
use Beziworld\Cloudflare\Testing\CloudflareFake;
use Beziworld\Cloudflare\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    config()->set('cloudflare.retry.sleep', 1);
});

it('retries transient failures of reads', function (): void {
    Http::fake([TestCase::API . '/zones/*' => Http::sequence()
        ->push(TestCase::error(10000, 'temporary'), 503)
        ->push('<html>502</html>', 502)
        ->push(TestCase::ok(['id' => TestCase::ZONE, 'name' => 'example.com', 'status' => 'active']))]);

    expect(Cloudflare::zones()->find()->name)->toBe('example.com');

    Http::assertSentCount(3);
});

it('does not retry client errors', function (): void {
    Http::fake(['*' => Http::response(TestCase::error(1000, 'Invalid API Token'), 401)]);

    expect(fn() => Cloudflare::zones()->find())->toThrow(AuthenticationException::class);

    Http::assertSentCount(1);
});

it('never retries writes', function (): void {
    Http::fake(['*' => Http::response(TestCase::error(10000, 'internal'), 500)]);

    expect(fn() => Cloudflare::dns()->add(null, 'A', 'www', '192.0.2.1'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('gives up after the configured attempts', function (): void {
    config()->set('cloudflare.retry.attempts', 2);
    Http::fake(['*' => Http::response(TestCase::error(10000, 'internal'), 502)]);

    expect(fn() => Cloudflare::zones()->find())->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('can disable retrying and override it per connection', function (): void {
    config()->set('cloudflare.retry.attempts', 1);
    config()->set('cloudflare.connections.legacy.retry', ['attempts' => 2, 'sleep' => 1]);
    Http::fake(['*' => Http::response([], 500)]);

    expect(fn() => Cloudflare::zones()->find())->toThrow(ApiException::class);

    Http::assertSentCount(1);

    expect(fn() => Cloudflare::connection('legacy')->api('GET', 'user'))->toThrow(ApiException::class);

    Http::assertSentCount(3);
});

it('retries connection errors and wraps the last one', function (): void {
    Http::fake(fn() => throw new ConnectionException('timed out'));

    expect(fn() => Cloudflare::verifyToken())->toThrow(ApiException::class, 'Could not connect to Cloudflare');
});

it('classifies transient failures', function (): void {
    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('cloudflare.log.channel', 'cloudflare-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'Cloudflare API request'
        && $context['method'] === 'GET'
        && $context['url'] === TestCase::API . '/user/tokens/verify'
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'CFTOKEN'));
    Log::shouldReceive('channel')->with('cloudflare-test')->andReturn($logger);
    Http::fake(['*' => Http::response(TestCase::ok(['id' => 'tok', 'status' => 'active']))]);

    app()->forgetInstance(CloudflareManager::class);
    Cloudflare::clearResolvedInstances();

    expect(Cloudflare::verifyToken()['status'])->toBe('active');
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/v1/x?apiKey=abc&page=2&access_token=t'))
        ->toBe('https://api.test/v1/x?apiKey=***&page=2&access_token=***')
        ->and(HttpLogger::maskedUrl('https://api.test/v1/x'))->toBe('https://api.test/v1/x');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'cloudflare', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['cloudflare'])->toMatchArray(['connections' => '2', 'default_connection' => 'default', 'log_channel' => 'none'])
        ->and($about['cloudflare']['credentials'])->toContain('CONFIGURED')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('CFTOKEN')->not->toContain('GLOBALKEY');
});

it('pings the default and a named connection', function (): void {
    Cloudflare::fake();

    $this->artisan('cloudflare:ping')->expectsOutputToContain('token active')->assertSuccessful();
    $this->artisan('cloudflare:ping', ['connection' => 'legacy'])->expectsOutputToContain('Global API Key accepted')->assertSuccessful();

    Cloudflare::assertSent(fn(Request $request): bool => $request->url() === TestCase::API . '/user');
});

it('reports a failed ping', function (): void {
    Http::fake(['*' => Http::response(TestCase::error(1000, 'Invalid API Token'), 401)]);

    $this->artisan('cloudflare:ping')->expectsOutputToContain('Invalid API Token')->assertFailed();
    $this->artisan('cloudflare:ping', ['connection' => 'missing'])->expectsOutputToContain('is not defined')->assertFailed();
});

it('fakes the common flows', function (): void {
    Cloudflare::fake();

    $zones = Cloudflare::zones()->list();
    $record = Cloudflare::dns()->add(null, 'A', 'shop', '192.0.2.10');
    Cloudflare::cache()->purgeUrls('example.com', ['https://example.com/app.css']);

    expect($zones[0]->id)->toBe(CloudflareFake::ZONE_ID)
        ->and($record->content)->toBe('192.0.2.10')
        ->and(Cloudflare::dns()->list())->toHaveCount(1)
        ->and(Cloudflare::ips()->ipv4)->not->toBeEmpty()
        ->and(Cloudflare::accounts())->toHaveCount(1)
        ->and(Cloudflare::zones()->create('shop.com')->name)->toBe('example.com')
        ->and(Turnstile::verify('token')->success)->toBeTrue();

    Cloudflare::assertDnsRecordCreated(fn(array $body): bool => $body['name'] === 'shop');
    Cloudflare::assertCachePurged(CloudflareFake::ZONE_ID, fn(array $body): bool => $body['files'] === ['https://example.com/app.css']);
    Cloudflare::assertCachePurged();
    Cloudflare::assertSent(fn(Request $request): bool => $request->hasHeader('Authorization', 'Bearer CFTOKEN'));
    Cloudflare::assertSentCount(9);
});

it('covers custom base urls of connections', function (): void {
    config()->set('cloudflare.connections.proxy', ['token' => 'T2', 'base_url' => 'https://cf-proxy.test/client/v4']);
    Cloudflare::fake();

    expect(Cloudflare::connection('proxy')->verifyToken()['status'])->toBe('active');

    Cloudflare::assertSentCount(1);
});

it('accepts response overrides', function (): void {
    Cloudflare::fake([
        'user/tokens/verify' => ['id' => 'tok', 'status' => 'disabled'],
        'zones/*' => ['success' => false, 'errors' => [['code' => 1001, 'message' => 'Invalid zone']], 'messages' => [], 'result' => null],
    ]);

    expect(Cloudflare::verifyToken()['status'])->toBe('disabled')
        ->and(fn() => Cloudflare::zones()->find())->toThrow(AuthenticationException::class);
});

it('fails assertions when nothing matches', function (): void {
    Cloudflare::fake();
    Cloudflare::assertNothingSent();
    Cloudflare::assertNotSent();

    expect(fn() => Cloudflare::assertCachePurged())->toThrow(AssertionFailedError::class)
        ->and(fn() => Cloudflare::assertDnsRecordCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => Cloudflare::assertSent())->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    Cloudflare::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    Cloudflare::assertNothingSent();
});
