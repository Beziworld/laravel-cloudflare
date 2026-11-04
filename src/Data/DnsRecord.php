<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Data;

use Beziworld\Cloudflare\Support\Values;

/**
 * DNS record as returned by GET /zones/{zone_id}/dns_records, also used as input for create and update.
 *
 * A TTL of 1 means "automatic". The ID is null for records not created yet.
 */
final readonly class DnsRecord
{
    /**
     * @param list<string> $tags
     * @param array<array-key, mixed>|null $data Structured data for SRV, CAA, LOC and similar types.
     */
    public function __construct(
        public string $type,
        public string $name,
        public string $content = '',
        public int $ttl = 1,
        public ?bool $proxied = null,
        public ?int $priority = null,
        public ?string $comment = null,
        public array $tags = [],
        public ?array $data = null,
        public ?string $id = null,
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $structured = is_array($data['data'] ?? null) ? $data['data'] : null;

        return new self(
            type: strtoupper(Values::string($data, 'type')),
            name: Values::string($data, 'name'),
            content: Values::string($data, 'content'),
            ttl: Values::int($data, 'ttl', 1),
            proxied: array_key_exists('proxied', $data) && is_bool($data['proxied']) ? $data['proxied'] : null,
            priority: Values::nullableInt($data, 'priority'),
            comment: Values::nullableString($data, 'comment'),
            tags: Values::strings($data, 'tags'),
            data: $structured,
            id: Values::nullableString($data, 'id'),
        );
    }

    /**
     * Request body for create, update and batch operations.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_filter([
            'type' => strtoupper($this->type),
            'name' => $this->name,
            'content' => $this->data === null ? $this->content : null,
            'ttl' => $this->ttl,
            'proxied' => $this->proxied,
            'priority' => $this->priority,
            'comment' => $this->comment,
            'tags' => $this->tags === [] ? null : $this->tags,
            'data' => $this->data,
        ], static fn(mixed $item): bool => $item !== null);
    }
}
