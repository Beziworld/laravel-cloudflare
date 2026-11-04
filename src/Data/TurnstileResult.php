<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Data;

use Beziworld\Cloudflare\Support\Values;
use DateTimeImmutable;
use Exception;

/**
 * Response of the Turnstile Siteverify API.
 */
final readonly class TurnstileResult
{
    /**
     * @param list<string> $errorCodes e.g. ["invalid-input-response"] or ["timeout-or-duplicate"].
     */
    public function __construct(
        public bool $success,
        public array $errorCodes = [],
        public ?string $hostname = null,
        public ?DateTimeImmutable $challengedAt = null,
        public ?string $action = null,
        public ?string $cdata = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $timestamp = Values::nullableString($data, 'challenge_ts');

        try {
            $challengedAt = $timestamp === null ? null : new DateTimeImmutable($timestamp);
        } catch (Exception) {
            $challengedAt = null;
        }

        return new self(
            success: ($data['success'] ?? false) === true,
            errorCodes: Values::strings($data, 'error-codes'),
            hostname: Values::nullableString($data, 'hostname'),
            challengedAt: $challengedAt,
            action: Values::nullableString($data, 'action'),
            cdata: Values::nullableString($data, 'cdata'),
        );
    }

    /**
     * Failed result used when Siteverify cannot be reached.
     */
    public static function unreachable(): self
    {
        return new self(false, ['internal-error']);
    }
}
