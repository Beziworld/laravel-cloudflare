<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare;

use Beziworld\Cloudflare\Data\TurnstileResult;
use Beziworld\Cloudflare\Exceptions\InvalidConfiguration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Server-side validation of Turnstile tokens with the Siteverify API.
 *
 * Tokens are valid for 300 seconds and can be validated only once, so a
 * failed request is never retried with the same token; an unreachable
 * Siteverify endpoint produces a failed result with the "internal-error"
 * code (fail closed).
 */
class TurnstileClient
{
    public const string SITEVERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /**
     * Name of the form field the widget submits.
     */
    public const string RESPONSE_FIELD = 'cf-turnstile-response';

    /**
     * Maximum length of a token accepted by Siteverify.
     */
    public const int MAX_TOKEN_LENGTH = 2048;

    public function __construct(
        private readonly HttpFactory $http,
        #[\SensitiveParameter]
        private readonly ?string $secretKey,
        private readonly int $timeout = 10,
    ) {}

    /**
     * Validates a token.
     *
     * @param string|null $remoteIp Visitor IP address, recommended.
     * @param string|null $idempotencyKey UUID allowing the same token to be validated again safely.
     * @param string|null $secretKey Overrides the configured secret, e.g. for a second widget.
     *
     * @throws InvalidConfiguration When no secret key is configured.
     */
    public function verify(?string $token, ?string $remoteIp = null, ?string $idempotencyKey = null, #[\SensitiveParameter] ?string $secretKey = null): TurnstileResult
    {
        $secret = $secretKey ?? $this->secretKey;

        if ($secret === null || $secret === '') {
            throw InvalidConfiguration::missingTurnstileSecret();
        }

        if ($token === null || trim($token) === '') {
            return new TurnstileResult(false, ['missing-input-response']);
        }

        if (strlen($token) > self::MAX_TOKEN_LENGTH) {
            return new TurnstileResult(false, ['invalid-input-response']);
        }

        try {
            $response = $this->http
                ->createPendingRequest()
                ->asForm()
                ->acceptJson()
                ->timeout($this->timeout)
                ->post(self::SITEVERIFY_URL, array_filter([
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $remoteIp,
                    'idempotency_key' => $idempotencyKey,
                ], static fn(?string $item): bool => $item !== null && $item !== ''));
        } catch (ConnectionException) {
            return TurnstileResult::unreachable();
        }

        $payload = $response->json();

        return is_array($payload) ? TurnstileResult::fromArray($payload) : TurnstileResult::unreachable();
    }
}
