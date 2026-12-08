<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare;

use Beziworld\Cloudflare\Exceptions\InvalidConfiguration;
use Beziworld\Cloudflare\Support\RetryPolicy;

/**
 * Validated, immutable settings of a single Cloudflare account connection.
 *
 * An API token (Authorization: Bearer) takes precedence over the legacy
 * Global API Key (X-Auth-Email and X-Auth-Key).
 */
final readonly class ConnectionConfig
{
    public const string BASE_URL = 'https://api.cloudflare.com/client/v4';

    public function __construct(
        public string $name,
        #[\SensitiveParameter]
        public ?string $token = null,
        public ?string $email = null,
        #[\SensitiveParameter]
        public ?string $key = null,
        public ?string $accountId = null,
        public ?string $zoneId = null,
        public string $baseUrl = self::BASE_URL,
        public int $timeout = 30,
        public int $connectTimeout = 10,
        public int $retryAttempts = 3,
        public int $retrySleep = 200,
    ) {}

    /**
     * @param array<string, mixed> $config Keys: token or email and key, account_id, zone_id, base_url, timeout, connect_timeout, retry.
     *
     * @throws InvalidConfiguration When no credentials are configured.
     */
    public static function fromArray(string $name, array $config): self
    {
        $token = self::string($config['token'] ?? null);
        $email = self::string($config['email'] ?? null);
        $key = self::string($config['key'] ?? null);

        if ($token === null && ($email === null || $key === null)) {
            throw InvalidConfiguration::missingCredentials($name);
        }

        return new self(
            name: $name,
            token: $token,
            email: $email,
            key: $key,
            accountId: self::string($config['account_id'] ?? null),
            zoneId: self::string($config['zone_id'] ?? null),
            baseUrl: rtrim(self::string($config['base_url'] ?? null) ?? self::BASE_URL, '/'),
            timeout: self::positiveInt($config['timeout'] ?? null, 30),
            connectTimeout: self::positiveInt($config['connect_timeout'] ?? null, 10),
            retryAttempts: self::positiveInt(data_get($config, 'retry.attempts'), 3),
            retrySleep: self::positiveInt(data_get($config, 'retry.sleep'), 200),
        );
    }

    /**
     * Authentication headers of the connection.
     *
     * @return array<string, string>
     */
    public function authHeaders(): array
    {
        if ($this->token !== null) {
            return ['Authorization' => 'Bearer ' . $this->token];
        }

        return ['X-Auth-Email' => (string) $this->email, 'X-Auth-Key' => (string) $this->key];
    }

    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retryAttempts, $this->retrySleep);
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function positiveInt(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : $default;
    }
}
