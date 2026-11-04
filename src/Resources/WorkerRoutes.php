<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Resources;

/**
 * Workers routes of a zone (/zones/{zone_id}/workers/routes).
 */
final class WorkerRoutes extends Resource
{
    /**
     * Routes: list of ['id' => ..., 'pattern' => 'example.com/api/*', 'script' => 'api-worker'].
     *
     * @return list<array<array-key, mixed>>
     */
    public function list(?string $zone = null): array
    {
        return self::rows($this->connection->result('GET', $this->zonePath($zone, 'workers/routes')));
    }

    /**
     * Routes requests matching the pattern to a Worker; a null script disables Workers for the pattern.
     *
     * @return array<array-key, mixed>
     */
    public function create(?string $zone, string $pattern, ?string $script): array
    {
        return self::map($this->connection->result('POST', $this->zonePath($zone, 'workers/routes'), array_filter([
            'pattern' => $pattern,
            'script' => $script,
        ], static fn(?string $item): bool => $item !== null)));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function update(?string $zone, string $id, string $pattern, ?string $script): array
    {
        return self::map($this->connection->result('PUT', $this->zonePath($zone, 'workers/routes/' . $id), array_filter([
            'pattern' => $pattern,
            'script' => $script,
        ], static fn(?string $item): bool => $item !== null)));
    }

    public function delete(?string $zone, string $id): void
    {
        $this->connection->send('DELETE', $this->zonePath($zone, 'workers/routes/' . $id));
    }
}
