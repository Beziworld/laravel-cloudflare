<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare;

use BadMethodCallException;
use Beziworld\Cloudflare\Exceptions\InvalidConfiguration;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;

/**
 * Resolves Cloudflare clients for any number of accounts.
 *
 * Named connections (each with its own API token, default account and
 * zone) are defined in config/cloudflare.php in the same way as database
 * connections; "base_url", "timeout" and "connect_timeout" outside
 * "connections" are shared defaults, as are "retry" and the optional
 * request logger. Clients for credentials stored at runtime, for example
 * per customer in the database, are created with using(). Calls made
 * directly on the manager go to the default connection.
 *
 * @mixin CloudflareClient
 */
class CloudflareManager
{
    /**
     * Top-level options inherited by every connection.
     */
    private const array SHARED_KEYS = ['base_url', 'timeout', 'connect_timeout', 'retry'];

    /** @var array<string, CloudflareClient> */
    private array $clients = [];

    public function __construct(
        private readonly Config $config,
        private readonly HttpFactory $http,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Client of a configured connection; the default connection when no name is given.
     *
     * @throws InvalidConfiguration When the connection is not defined or has no credentials.
     */
    public function connection(?string $name = null): CloudflareClient
    {
        $name ??= $this->defaultConnection();

        return $this->clients[$name] ??= $this->resolve($name);
    }

    /**
     * Client for credentials provided at runtime, merged with the shared options.
     *
     * @param ConnectionConfig|array<string, mixed> $config Keys as in a connection: token (or email and key), account_id, zone_id, ...
     */
    public function using(ConnectionConfig|array $config, string $name = 'runtime'): CloudflareClient
    {
        $config = $config instanceof ConnectionConfig ? $config : ConnectionConfig::fromArray($name, self::merge($this->shared(), $config));

        return new CloudflareClient(new Connection($this->http, $config, $this->logger));
    }

    public function defaultConnection(): string
    {
        $default = $this->config->get('cloudflare.default');

        return is_string($default) && $default !== '' ? $default : 'default';
    }

    /**
     * Names of the configured connections.
     *
     * @return list<string>
     */
    public function connectionNames(): array
    {
        $connections = $this->config->get('cloudflare.connections');

        return is_array($connections) ? array_map(strval(...), array_keys($connections)) : [];
    }

    /**
     * Forgets resolved clients so that they are rebuilt from the configuration.
     */
    public function purge(?string $name = null): void
    {
        if ($name === null) {
            $this->clients = [];

            return;
        }

        unset($this->clients[$name]);
    }

    /**
     * @param array<array-key, mixed> $arguments
     */
    public function __call(string $method, array $arguments): mixed
    {
        $callable = [$this->connection(), $method];

        if (! is_callable($callable)) {
            throw new BadMethodCallException(sprintf('Method %s::%s does not exist.', CloudflareClient::class, $method));
        }

        return $callable(...$arguments);
    }

    private function resolve(string $name): CloudflareClient
    {
        $config = $this->config->get('cloudflare.connections.' . $name);

        if (! is_array($config)) {
            throw InvalidConfiguration::unknownConnection($name);
        }

        return new CloudflareClient(new Connection($this->http, ConnectionConfig::fromArray($name, self::merge($this->shared(), $config)), $this->logger));
    }

    /**
     * Applies connection options over the shared ones; empty values (unset environment variables) do not override.
     *
     * @param array<string, mixed> $shared
     * @param array<array-key, mixed> $connection
     * @return array<string, mixed>
     */
    private static function merge(array $shared, array $connection): array
    {
        foreach ($connection as $key => $value) {
            if ($value !== null && $value !== '') {
                $shared[(string) $key] = $value;
            }
        }

        return $shared;
    }

    /**
     * @return array<string, mixed>
     */
    private function shared(): array
    {
        $shared = [];

        foreach (self::SHARED_KEYS as $key) {
            $shared[$key] = $this->config->get('cloudflare.' . $key);
        }

        return $shared;
    }
}
