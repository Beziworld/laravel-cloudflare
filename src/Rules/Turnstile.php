<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Rules;

use Beziworld\Cloudflare\Data\TurnstileResult;
use Beziworld\Cloudflare\TurnstileClient;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Request;

/**
 * Validates a Turnstile token with the Siteverify API.
 *
 * Usage: ['cf-turnstile-response' => ['required', new Turnstile(action: 'login')]]
 * or the string rule 'turnstile'. The visitor IP address is taken from the
 * current request (respecting trusted proxies). Optionally the action and
 * hostname reported by Cloudflare are compared with the expected values.
 */
final class Turnstile implements ValidationRule
{
    private ?TurnstileResult $result = null;

    public function __construct(
        private readonly ?string $action = null,
        private readonly ?string $hostname = null,
        private readonly ?TurnstileClient $client = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $this->passes($value)) {
            $fail('cloudflare::validation.turnstile')->translate();
        }
    }

    /**
     * Verifies the token and checks the expected action and hostname.
     */
    public function passes(mixed $value): bool
    {
        $request = app(Request::class);
        $client = $this->client ?? app(TurnstileClient::class);

        $this->result = $client->verify(is_string($value) ? $value : null, $request->ip());

        return $this->result->success
            && ($this->action === null || $this->result->action === $this->action)
            && ($this->hostname === null || $this->result->hostname === $this->hostname);
    }

    /**
     * Result of the last verification, e.g. to log the error codes.
     */
    public function result(): ?TurnstileResult
    {
        return $this->result;
    }
}
