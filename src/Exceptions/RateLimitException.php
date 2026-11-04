<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Exceptions;

/**
 * Raised when Cloudflare answers HTTP 429 (1200 requests per five minutes per
 * user, 200 per second per IP). The request is not retried automatically;
 * retryAfter() returns the delay suggested by the Retry-After header.
 */
final class RateLimitException extends ApiException
{
    private ?int $retryAfter = null;

    public function withRetryAfter(?int $seconds): self
    {
        $this->retryAfter = $seconds;

        return $this;
    }

    /**
     * Seconds until more capacity is available, when Cloudflare reported it.
     */
    public function retryAfter(): ?int
    {
        return $this->retryAfter;
    }
}
