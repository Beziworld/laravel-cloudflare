<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Resources;

use Beziworld\Cloudflare\Data\DnsRecord;

/**
 * DNS records of a zone (/zones/{zone_id}/dns_records).
 */
final class Dns extends Resource
{
    /**
     * Records of the zone (all pages), optionally filtered.
     *
     * @param array<string, scalar> $filters e.g. ['type' => 'A', 'name' => 'www.example.com', 'content' => '...'].
     * @return list<DnsRecord>
     */
    public function list(?string $zone = null, array $filters = []): array
    {
        return array_map(DnsRecord::fromArray(...), $this->connection->all($this->zonePath($zone, 'dns_records'), $filters, 100));
    }

    public function find(?string $zone, string $id): DnsRecord
    {
        return DnsRecord::fromArray(self::map($this->connection->result('GET', $this->zonePath($zone, 'dns_records/' . $id))));
    }

    /**
     * Records with the given type and full name, e.g. findByName('example.com', 'TXT', '_acme-challenge.example.com').
     *
     * @return list<DnsRecord>
     */
    public function findByName(?string $zone, string $type, string $name): array
    {
        return $this->list($zone, ['type' => strtoupper($type), 'name' => strtolower($name)]);
    }

    public function create(?string $zone, DnsRecord $record): DnsRecord
    {
        return DnsRecord::fromArray(self::map($this->connection->result('POST', $this->zonePath($zone, 'dns_records'), $record->toArray())));
    }

    /**
     * Shortcut for create(): add('example.com', 'A', 'www', '192.0.2.1', proxied: true).
     *
     * @param int $ttl Seconds, or 1 for automatic.
     */
    public function add(?string $zone, string $type, string $name, string $content, int $ttl = 1, ?bool $proxied = null, ?int $priority = null, ?string $comment = null): DnsRecord
    {
        return $this->create($zone, new DnsRecord($type, $name, $content, $ttl, $proxied, $priority, $comment));
    }

    /**
     * Replaces a record (PUT): fields not given are reset to their defaults.
     */
    public function update(?string $zone, string $id, DnsRecord $record): DnsRecord
    {
        return DnsRecord::fromArray(self::map($this->connection->result('PUT', $this->zonePath($zone, 'dns_records/' . $id), $record->toArray())));
    }

    /**
     * Changes selected fields of a record (PATCH), e.g. ['content' => '192.0.2.2', 'proxied' => false].
     *
     * @param array<string, mixed> $changes
     */
    public function patch(?string $zone, string $id, array $changes): DnsRecord
    {
        return DnsRecord::fromArray(self::map($this->connection->result('PATCH', $this->zonePath($zone, 'dns_records/' . $id), $changes)));
    }

    public function delete(?string $zone, string $id): void
    {
        $this->connection->send('DELETE', $this->zonePath($zone, 'dns_records/' . $id));
    }

    /**
     * Applies deletes, patches, puts and posts in one atomic request, in that order.
     *
     * @param list<DnsRecord> $posts Records to create.
     * @param list<DnsRecord> $puts Records to replace (with ID).
     * @param list<array<string, mixed>> $patches Partial changes, each with "id".
     * @param list<string> $deletes IDs of records to delete.
     * @return array<array-key, mixed> Result with "deletes", "patches", "puts" and "posts".
     */
    public function batch(?string $zone, array $posts = [], array $puts = [], array $patches = [], array $deletes = []): array
    {
        return self::map($this->connection->result('POST', $this->zonePath($zone, 'dns_records/batch'), array_filter([
            'deletes' => array_map(static fn(string $id): array => ['id' => $id], $deletes),
            'patches' => $patches,
            'puts' => array_map(static fn(DnsRecord $record): array => ['id' => $record->id] + $record->toArray(), $puts),
            'posts' => array_map(static fn(DnsRecord $record): array => $record->toArray(), $posts),
        ], static fn(array $items): bool => $items !== [])));
    }

    /**
     * Exports the zone as a BIND zone file.
     */
    public function export(?string $zone = null): string
    {
        return $this->connection->text('GET', $this->zonePath($zone, 'dns_records/export'));
    }

    /**
     * Imports records from a BIND zone file; returns ['recs_added' => ..., 'total_records_parsed' => ...].
     *
     * @return array<array-key, mixed>
     */
    public function import(?string $zone, string $bindFile, bool $proxied = false): array
    {
        return self::map($this->connection->upload($this->zonePath($zone, 'dns_records/import'), 'file', $bindFile, 'zone.txt', ['proxied' => $proxied]));
    }
}
