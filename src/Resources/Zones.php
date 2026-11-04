<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Resources;

use Beziworld\Cloudflare\Data\Zone;

/**
 * Zones and zone settings (/zones).
 */
final class Zones extends Resource
{
    /**
     * Every zone visible to the credentials (all pages).
     *
     * @param array<string, scalar> $filters e.g. ['status' => 'active', 'account.id' => '...'].
     * @return list<Zone>
     */
    public function list(array $filters = []): array
    {
        return array_map(Zone::fromArray(...), $this->connection->all('zones', $filters, 50));
    }

    public function find(?string $zone = null): Zone
    {
        return Zone::fromArray(self::map($this->connection->result('GET', $this->zonePath($zone))));
    }

    /**
     * Returns the zone with the given name, or null when the credentials cannot see it.
     */
    public function findByName(string $name): ?Zone
    {
        $rows = self::rows($this->connection->result('GET', 'zones', ['name' => strtolower($name)]));

        return $rows === [] ? null : Zone::fromArray($rows[0]);
    }

    /**
     * Adds a zone to an account; the returned zone lists the name servers to set at the registrar.
     *
     * @param string $type "full" (Cloudflare DNS) or "partial" (CNAME setup).
     */
    public function create(string $name, ?string $accountId = null, string $type = 'full', bool $jumpStart = false): Zone
    {
        return Zone::fromArray(self::map($this->connection->result('POST', 'zones', [
            'name' => strtolower($name),
            'account' => ['id' => $this->connection->accountId($accountId)],
            'type' => $type,
            'jump_start' => $jumpStart,
        ])));
    }

    /**
     * Removes the zone from Cloudflare. This cannot be undone.
     */
    public function delete(string $zone): void
    {
        $this->connection->send('DELETE', $this->zonePath($zone));
    }

    /**
     * Pauses Cloudflare (DNS only, no proxying) or resumes it.
     */
    public function pause(?string $zone = null, bool $paused = true): Zone
    {
        return Zone::fromArray(self::map($this->connection->result('PATCH', $this->zonePath($zone), ['paused' => $paused])));
    }

    /**
     * Requests a new activation check of the name servers.
     */
    public function activationCheck(?string $zone = null): void
    {
        $this->connection->send('PUT', $this->zonePath($zone, 'activation_check'));
    }

    /**
     * All settings of the zone keyed by setting ID, e.g. ['ssl' => 'full', 'always_use_https' => 'on'].
     *
     * @return array<string, mixed>
     */
    public function settings(?string $zone = null): array
    {
        $settings = [];

        foreach (self::rows($this->connection->result('GET', $this->zonePath($zone, 'settings'))) as $row) {
            if (is_string($row['id'] ?? null)) {
                $settings[$row['id']] = $row['value'] ?? null;
            }
        }

        return $settings;
    }

    /**
     * Value of a single setting, e.g. setting('example.com', 'min_tls_version') returns "1.2".
     */
    public function setting(?string $zone, string $setting): mixed
    {
        return self::map($this->connection->result('GET', $this->zonePath($zone, 'settings/' . $setting)))['value'] ?? null;
    }

    /**
     * Changes a single setting and returns the new value.
     */
    public function updateSetting(?string $zone, string $setting, mixed $value): mixed
    {
        return self::map($this->connection->result('PATCH', $this->zonePath($zone, 'settings/' . $setting), ['value' => $value]))['value'] ?? null;
    }

    /**
     * Enables or disables Development Mode (bypasses the cache for three hours).
     */
    public function developmentMode(?string $zone = null, bool $enabled = true): void
    {
        $this->updateSetting($zone, 'development_mode', $enabled ? 'on' : 'off');
    }
}
