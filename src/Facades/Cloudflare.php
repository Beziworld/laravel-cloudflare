<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Facades;

use Beziworld\Cloudflare\CloudflareManager;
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
    protected static function getFacadeAccessor(): string
    {
        return CloudflareManager::class;
    }
}
