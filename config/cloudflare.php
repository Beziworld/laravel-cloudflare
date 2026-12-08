<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default connection
    |--------------------------------------------------------------------------
    |
    | Name of the connection used by the Cloudflare facade when no connection
    | is selected explicitly with Cloudflare::connection().
    |
    */

    'default' => env('CLOUDFLARE_CONNECTION', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Shared options
    |--------------------------------------------------------------------------
    */

    'base_url' => env('CLOUDFLARE_BASE_URL', 'https://api.cloudflare.com/client/v4'),
    'timeout' => (int) env('CLOUDFLARE_TIMEOUT', 30),
    'connect_timeout' => (int) env('CLOUDFLARE_CONNECT_TIMEOUT', 10),

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Read requests (GET and HEAD) are retried after connection errors, HTTP
    | 429 and 5xx responses with an exponential delay (attempts is the total
    | number of tries, 1 disables retrying). Writes such as cache purges or
    | DNS changes are never repeated automatically. A connection may override
    | "retry" with its own array.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and credentials are never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('CLOUDFLARE_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('CLOUDFLARE_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('CLOUDFLARE_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Connections (Cloudflare accounts)
    |--------------------------------------------------------------------------
    |
    | Use an API token (My Profile > API Tokens) scoped to the zones and
    | permissions the application needs. The legacy Global API Key ("email"
    | and "key") is supported but not recommended. "zone_id" is used when a
    | method is called without a zone; "account_id" is needed to create zones
    | and for account-level IP access rules.
    |
    */

    'connections' => [

        'default' => [
            'token' => env('CLOUDFLARE_API_TOKEN'),
            'email' => env('CLOUDFLARE_EMAIL'),
            'key' => env('CLOUDFLARE_API_KEY'),
            'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
            'zone_id' => env('CLOUDFLARE_ZONE_ID'),
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Turnstile
    |--------------------------------------------------------------------------
    |
    | Secret and site key of the Turnstile widget. For automated tests use the
    | documented test keys, e.g. secret 1x0000000000000000000000000000000AA
    | (always passes) or 2x0000000000000000000000000000000AA (always fails).
    |
    */

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
        'timeout' => (int) env('TURNSTILE_TIMEOUT', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trusted proxies
    |--------------------------------------------------------------------------
    |
    | Cache of the Cloudflare edge IP ranges used by the
    | TrustCloudflareProxies middleware. "cache_store" null uses the default
    | cache store.
    |
    */

    'trusted_proxies' => [
        'cache_store' => env('CLOUDFLARE_IPS_CACHE_STORE'),
        'cache_ttl' => (int) env('CLOUDFLARE_IPS_CACHE_TTL', 86400),
    ],

];
