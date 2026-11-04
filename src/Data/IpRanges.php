<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Data;

use Beziworld\Cloudflare\Support\Values;

/**
 * IP ranges used by the Cloudflare edge, as returned by GET /ips.
 */
final readonly class IpRanges
{
    /**
     * @param list<string> $ipv4 IPv4 CIDR blocks.
     * @param list<string> $ipv6 IPv6 CIDR blocks.
     */
    public function __construct(
        public array $ipv4,
        public array $ipv6,
        public ?string $etag = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            ipv4: Values::strings($data, 'ipv4_cidrs'),
            ipv6: Values::strings($data, 'ipv6_cidrs'),
            etag: Values::nullableString($data, 'etag'),
        );
    }

    /**
     * IPv4 and IPv6 ranges together.
     *
     * @return list<string>
     */
    public function all(): array
    {
        return [...$this->ipv4, ...$this->ipv6];
    }
}
