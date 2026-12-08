<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Facades;

use Beziworld\Cloudflare\CloudflareManager;
use Beziworld\Cloudflare\Testing\CloudflareFake;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\Cloudflare\CloudflareClient connection(?string $name = null)
 * @method static \Beziworld\Cloudflare\CloudflareClient using(\Beziworld\Cloudflare\ConnectionConfig|array<string, mixed> $config, string $name = 'runtime')
 * @method static list<string> connectionNames()
 * @method static string defaultConnection()
 * @method static void purge(?string $name = null)
 * @method static \Beziworld\Cloudflare\Resources\Zones zones()
 * @method static \Beziworld\Cloudflare\Resources\Dns dns()
 * @method static \Beziworld\Cloudflare\Resources\Cache cache()
 * @method static \Beziworld\Cloudflare\Resources\Ssl ssl()
 * @method static \Beziworld\Cloudflare\Resources\Rulesets rulesets()
 * @method static \Beziworld\Cloudflare\Resources\AccessRules accessRules()
 * @method static \Beziworld\Cloudflare\Resources\PageRules pageRules()
 * @method static \Beziworld\Cloudflare\Resources\WorkerRoutes workerRoutes()
 * @method static \Beziworld\Cloudflare\Data\IpRanges ips()
 * @method static array<array-key, mixed> verifyToken()
 * @method static list<array<array-key, mixed>> accounts()
 * @method static mixed api(string $method, string $path, array<string, mixed> $data = [], array<string, mixed> $query = [])
 * @method static array<array-key, mixed> request(string $method, string $path, array<string, mixed> $data = [], array<string, mixed> $query = [])
 *
 * @see CloudflareManager
 * @see \Beziworld\Cloudflare\CloudflareClient
 */
final class Cloudflare extends Facade
{
    /**
     * Replaces Cloudflare HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an API path pattern, see CloudflareFake::fake().
     */
    public static function fake(array $responses = []): CloudflareFake
    {
        /** @var array<string, array<array-key, mixed>|\GuzzleHttp\Promise\PromiseInterface|\Illuminate\Http\Client\Response|(Closure(\Illuminate\Http\Client\Request): mixed)> $responses */
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertCachePurged(?string $zoneId = null, ?Closure $callback = null): void
    {
        self::testDouble()->assertCachePurged($zoneId, $callback);
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertDnsRecordCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertDnsRecordCreated($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return CloudflareManager::class;
    }

    private static function testDouble(): CloudflareFake
    {
        $app = static::getFacadeApplication();

        if ($app === null) {
            return new CloudflareFake(new HttpFactory());
        }

        $config = $app->make(Config::class);
        $baseUrls = [];

        foreach ([$config->get('cloudflare.base_url'), ...array_map(
            static fn(mixed $connection): mixed => is_array($connection) ? ($connection['base_url'] ?? null) : null,
            (array) $config->get('cloudflare.connections', []),
        )] as $url) {
            if (is_string($url) && $url !== '') {
                $baseUrls[] = $url;
            }
        }

        return new CloudflareFake($app->make(HttpFactory::class), $baseUrls);
    }
}
