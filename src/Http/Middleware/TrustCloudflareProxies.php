<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Http\Middleware;

use Beziworld\Cloudflare\TrustedProxies;
use Illuminate\Http\Middleware\TrustProxies;

/**
 * TrustProxies middleware that trusts the Cloudflare edge IP ranges in
 * addition to the proxies configured for the application.
 *
 * Replace the framework middleware in bootstrap/app.php:
 * $middleware->replace(TrustProxies::class, TrustCloudflareProxies::class).
 */
class TrustCloudflareProxies extends TrustProxies
{
    public function __construct(
        private readonly TrustedProxies $cloudflare,
    ) {}

    /**
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $configured = parent::proxies();

        if ($configured === '*' || $configured === '**') {
            return $configured;
        }

        $configured = is_string($configured) ? array_map(trim(...), explode(',', $configured)) : ($configured ?? []);

        return array_values(array_unique([...$configured, ...$this->cloudflare->ranges()]));
    }
}
