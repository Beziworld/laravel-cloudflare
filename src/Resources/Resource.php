<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Resources;

use Beziworld\Cloudflare\Connection;
use Beziworld\Cloudflare\Support\Values;

/**
 * Base class of API areas grouped by topic (zones, DNS, cache, ...).
 *
 * Methods taking a "$zone" argument accept a zone ID, a zone name such as
 * "example.com", or null for the zone_id configured on the connection.
 */
abstract class Resource
{
    public function __construct(
        protected readonly Connection $connection,
    ) {}

    /**
     * @return list<array<array-key, mixed>>
     */
    protected static function rows(mixed $data): array
    {
        return Values::rows($data);
    }

    /**
     * @return array<array-key, mixed>
     */
    protected static function map(mixed $data): array
    {
        return is_array($data) ? $data : [];
    }

    protected function zonePath(?string $zone, string $suffix = ''): string
    {
        return 'zones/' . $this->connection->zoneId($zone) . ($suffix === '' ? '' : '/' . ltrim($suffix, '/'));
    }
}
