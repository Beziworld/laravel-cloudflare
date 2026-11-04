<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Resources;

use Beziworld\Cloudflare\Support\Values;

/**
 * IP Access rules (/firewall/access_rules/rules) for a zone, or for the
 * whole account when no zone is given and the connection has an account_id.
 *
 * The rule target is derived from the value: IPv4 or IPv6 address (ip),
 * CIDR range (ip_range), "AS13335" (asn) or a two-letter country code (country).
 */
final class AccessRules extends Resource
{
    /**
     * @param array<string, scalar> $filters e.g. ['mode' => 'block', 'configuration.value' => '192.0.2.1'].
     * @return list<array<array-key, mixed>>
     */
    public function list(?string $zone = null, array $filters = []): array
    {
        return $this->connection->all($this->rulesPath($zone), $filters, 100);
    }

    /**
     * @param string $mode One of: block, challenge, js_challenge, managed_challenge, whitelist.
     * @return array<array-key, mixed> The created rule.
     */
    public function create(string $mode, string $value, ?string $notes = null, ?string $zone = null): array
    {
        return self::map($this->connection->result('POST', $this->rulesPath($zone), array_filter([
            'mode' => $mode,
            'configuration' => ['target' => self::target($value), 'value' => $value],
            'notes' => $notes,
        ], static fn(mixed $item): bool => $item !== null)));
    }

    /**
     * @return array<array-key, mixed>
     */
    public function block(string $value, ?string $notes = null, ?string $zone = null): array
    {
        return $this->create('block', $value, $notes, $zone);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function challenge(string $value, ?string $notes = null, ?string $zone = null): array
    {
        return $this->create('managed_challenge', $value, $notes, $zone);
    }

    /**
     * Allows the value through the security features ("whitelist" mode).
     *
     * @return array<array-key, mixed>
     */
    public function allow(string $value, ?string $notes = null, ?string $zone = null): array
    {
        return $this->create('whitelist', $value, $notes, $zone);
    }

    public function delete(string $id, ?string $zone = null): void
    {
        $this->connection->send('DELETE', $this->rulesPath($zone) . '/' . $id);
    }

    /**
     * Removes every rule whose configured value equals $value; returns the number of removed rules.
     */
    public function deleteByValue(string $value, ?string $zone = null): int
    {
        $removed = 0;

        foreach ($this->list($zone, ['configuration.value' => $value]) as $rule) {
            $id = Values::nullableString($rule, 'id');

            if ($id !== null) {
                $this->delete($id, $zone);
                $removed++;
            }
        }

        return $removed;
    }

    public static function target(string $value): string
    {
        return match (true) {
            filter_var($value, FILTER_VALIDATE_IP) !== false => 'ip',
            str_contains($value, '/') => 'ip_range',
            preg_match('/^AS\d+$/i', $value) === 1 => 'asn',
            preg_match('/^[A-Z]{2}$/', $value) === 1 => 'country',
            default => 'ip',
        };
    }

    private function rulesPath(?string $zone): string
    {
        if ($zone === null && $this->connection->config()->zoneId === null) {
            return 'accounts/' . $this->connection->accountId() . '/firewall/access_rules/rules';
        }

        return $this->zonePath($zone, 'firewall/access_rules/rules');
    }
}
