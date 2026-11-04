<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Facades;

use Beziworld\Cloudflare\TurnstileClient;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\Cloudflare\Data\TurnstileResult verify(?string $token, ?string $remoteIp = null, ?string $idempotencyKey = null, ?string $secretKey = null)
 *
 * @see TurnstileClient
 */
final class Turnstile extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return TurnstileClient::class;
    }
}
