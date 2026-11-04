<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Exceptions;

use Throwable;

/**
 * Raised when the Cloudflare API reports "success": false or cannot be reached.
 */
class ApiException extends CloudflareException
{
    /**
     * @param list<array{code: int, message: string}> $errors Errors of the response envelope.
     * @param array<array-key, mixed> $payload Decoded response body.
     */
    final public function __construct(
        string $message,
        private readonly string $operation,
        private readonly array $errors = [],
        private readonly ?int $httpStatus = null,
        private readonly array $payload = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $errors[0]['code'] ?? $httpStatus ?? 0, $previous);
    }

    /**
     * @param list<array{code: int, message: string}> $errors
     * @param array<array-key, mixed> $payload
     */
    public static function failed(string $operation, array $errors, int $httpStatus, array $payload = []): static
    {
        $summary = $errors === []
            ? 'HTTP ' . $httpStatus
            : implode('; ', array_map(static fn(array $error): string => $error['message'] . ' (' . $error['code'] . ')', $errors));

        return new static(sprintf('Cloudflare %s failed: %s', $operation, $summary), $operation, $errors, $httpStatus, $payload);
    }

    public static function transport(string $operation, Throwable $previous): self
    {
        return new self(sprintf('Could not connect to Cloudflare for %s: %s', $operation, $previous->getMessage()), $operation, previous: $previous);
    }

    public static function unexpectedResponse(string $operation, int $httpStatus): self
    {
        return new self(sprintf('Cloudflare %s returned an unexpected response (HTTP %d).', $operation, $httpStatus), $operation, httpStatus: $httpStatus);
    }

    /**
     * Request line, e.g. "POST /zones/{id}/dns_records".
     */
    public function operation(): string
    {
        return $this->operation;
    }

    /**
     * @return list<array{code: int, message: string}>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Whether any error of the response has the given Cloudflare error code, e.g. 81057 (record already exists).
     */
    public function hasErrorCode(int $code): bool
    {
        foreach ($this->errors as $error) {
            if ($error['code'] === $code) {
                return true;
            }
        }

        return false;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }
}
