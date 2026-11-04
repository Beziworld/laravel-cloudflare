<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Data;

use Beziworld\Cloudflare\Support\Values;

/**
 * Zone (domain) as returned by GET /zones.
 */
final readonly class Zone
{
    /**
     * @param list<string> $nameServers Cloudflare name servers assigned to the zone.
     * @param array<array-key, mixed> $raw Complete record returned by Cloudflare.
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $status,
        public bool $paused,
        public string $type,
        public array $nameServers,
        public ?string $accountId,
        public ?string $plan,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $account = is_array($data['account'] ?? null) ? $data['account'] : [];
        $plan = is_array($data['plan'] ?? null) ? $data['plan'] : [];

        return new self(
            id: Values::string($data, 'id'),
            name: Values::string($data, 'name'),
            status: Values::string($data, 'status'),
            paused: Values::bool($data, 'paused'),
            type: Values::string($data, 'type', 'full'),
            nameServers: Values::strings($data, 'name_servers'),
            accountId: Values::nullableString($account, 'id'),
            plan: Values::nullableString($plan, 'name'),
            raw: $data,
        );
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
