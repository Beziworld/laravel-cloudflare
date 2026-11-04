<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare;

use Beziworld\Cloudflare\Data\IpRanges;
use Beziworld\Cloudflare\Resources\AccessRules;
use Beziworld\Cloudflare\Resources\Cache;
use Beziworld\Cloudflare\Resources\Dns;
use Beziworld\Cloudflare\Resources\PageRules;
use Beziworld\Cloudflare\Resources\Rulesets;
use Beziworld\Cloudflare\Resources\Ssl;
use Beziworld\Cloudflare\Resources\WorkerRoutes;
use Beziworld\Cloudflare\Resources\Zones;

/**
 * Entry point to a single Cloudflare account (API token or Global API Key), grouping the API by topic.
 */
class CloudflareClient
{
    public function __construct(
        private readonly Connection $connection,
    ) {}

    public function connection(): Connection
    {
        return $this->connection;
    }

    public function zones(): Zones
    {
        return new Zones($this->connection);
    }

    public function dns(): Dns
    {
        return new Dns($this->connection);
    }

    public function cache(): Cache
    {
        return new Cache($this->connection);
    }

    public function ssl(): Ssl
    {
        return new Ssl($this->connection);
    }

    public function rulesets(): Rulesets
    {
        return new Rulesets($this->connection);
    }

    public function accessRules(): AccessRules
    {
        return new AccessRules($this->connection);
    }

    public function pageRules(): PageRules
    {
        return new PageRules($this->connection);
    }

    public function workerRoutes(): WorkerRoutes
    {
        return new WorkerRoutes($this->connection);
    }

    /**
     * IP ranges of the Cloudflare edge (GET /ips).
     */
    public function ips(): IpRanges
    {
        $result = $this->connection->result('GET', 'ips');

        return IpRanges::fromArray(is_array($result) ? $result : []);
    }

    /**
     * Verifies the API token; returns ['id' => ..., 'status' => 'active', ...].
     *
     * @return array<array-key, mixed>
     */
    public function verifyToken(): array
    {
        $result = $this->connection->result('GET', 'user/tokens/verify');

        return is_array($result) ? $result : [];
    }

    /**
     * Accounts the credentials have access to.
     *
     * @return list<array<array-key, mixed>>
     */
    public function accounts(): array
    {
        return $this->connection->all('accounts', [], 50);
    }

    /**
     * Calls any endpoint and returns the "result" member of the envelope.
     *
     * @param array<string, mixed> $data JSON body for POST, PUT and PATCH; query for GET and DELETE.
     * @param array<string, mixed> $query
     */
    public function api(string $method, string $path, array $data = [], array $query = []): mixed
    {
        return $this->connection->result($method, $path, $data, $query);
    }

    /**
     * Calls any endpoint and returns the complete envelope, including "result_info" and "messages".
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $query
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $path, array $data = [], array $query = []): array
    {
        return $this->connection->send($method, $path, $data, $query);
    }
}
