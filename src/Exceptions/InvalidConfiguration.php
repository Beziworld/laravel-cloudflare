<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Exceptions;

/**
 * Raised when a connection or the Turnstile secret is not configured, or a
 * required identifier (zone, account) cannot be determined.
 */
final class InvalidConfiguration extends CloudflareException
{
    public static function missingCredentials(string $connection): self
    {
        return new self(sprintf('Cloudflare connection "%s" needs a "token" (recommended) or an "email" and "key" (Global API Key).', $connection));
    }

    public static function unknownConnection(string $connection): self
    {
        return new self(sprintf('Cloudflare connection "%s" is not defined in config/cloudflare.php.', $connection));
    }

    public static function missingAccount(string $connection): self
    {
        return new self(sprintf('Cloudflare connection "%s" has no "account_id"; pass the account ID explicitly.', $connection));
    }

    public static function missingZone(string $connection): self
    {
        return new self(sprintf('No zone given and Cloudflare connection "%s" has no "zone_id".', $connection));
    }

    public static function missingTurnstileSecret(): self
    {
        return new self('The Turnstile secret key is not configured (cloudflare.turnstile.secret_key, TURNSTILE_SECRET_KEY).');
    }

    public static function unknownZone(string $zone): self
    {
        return new self(sprintf('Cloudflare zone "%s" was not found for this token.', $zone));
    }
}
