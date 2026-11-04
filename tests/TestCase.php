<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Tests;

use Beziworld\Cloudflare\CloudflareManager;
use Beziworld\Cloudflare\CloudflareServiceProvider;
use Beziworld\Cloudflare\Facades\Cloudflare;
use Beziworld\Cloudflare\TrustedProxies;
use Beziworld\Cloudflare\TurnstileClient;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    public const string API = 'https://api.cloudflare.com/client/v4';

    public const string ZONE = '023e105f4ecef8ad9ca31a8372d0c353';

    public const string ACCOUNT = '01a7362d577a6c3019a474fd6f485823';

    protected function getPackageProviders($app): array
    {
        return [CloudflareServiceProvider::class];
    }

    /**
     * Replaces all previously registered HTTP stubs instead of appending to them.
     *
     * @param array<string, mixed> $stubs
     */
    public static function refake(array $stubs): void
    {
        Http::swap(new Factory(app('events')));
        Http::fake($stubs);

        app()->forgetInstance(CloudflareManager::class);
        app()->forgetInstance(TurnstileClient::class);
        app()->forgetInstance(TrustedProxies::class);
        Cloudflare::clearResolvedInstances();
    }

    /**
     * Success envelope.
     *
     * @param array<string, mixed>|null $resultInfo
     * @return array<string, mixed>
     */
    public static function ok(mixed $result = null, ?array $resultInfo = null): array
    {
        return array_filter([
            'success' => true,
            'errors' => [],
            'messages' => [],
            'result' => $result,
            'result_info' => $resultInfo,
        ], static fn(mixed $item): bool => $item !== null);
    }

    /**
     * Error envelope.
     *
     * @return array<string, mixed>
     */
    public static function error(int $code, string $message): array
    {
        return ['success' => false, 'errors' => [['code' => $code, 'message' => $message]], 'messages' => [], 'result' => null];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('cloudflare.connections.default', [
            'token' => 'CFTOKEN',
            'account_id' => self::ACCOUNT,
            'zone_id' => self::ZONE,
        ]);
        $app['config']->set('cloudflare.connections.legacy', [
            'email' => 'admin@example.com',
            'key' => 'GLOBALKEY',
        ]);
        $app['config']->set('cloudflare.turnstile.secret_key', 'TURNSTILE-SECRET');
        $app['config']->set('cache.default', 'array');
    }
}
