<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare;

use Beziworld\Cloudflare\Exceptions\ApiException;
use Beziworld\Cloudflare\Exceptions\AuthenticationException;
use Beziworld\Cloudflare\Exceptions\InvalidConfiguration;
use Beziworld\Cloudflare\Exceptions\RateLimitException;
use Beziworld\Cloudflare\Support\HttpLogger;
use Beziworld\Cloudflare\Support\Values;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Psr\Log\LoggerInterface;

/**
 * HTTP transport for the Cloudflare API v4.
 *
 * Every JSON response uses the envelope {success, errors, messages, result,
 * result_info}; "success": false becomes an ApiException, rejected
 * credentials an AuthenticationException and HTTP 429 a RateLimitException.
 * Only reads (GET and HEAD) are retried after transient failures; writes are
 * never repeated automatically, so a failed write is never sent twice.
 */
class Connection
{
    /**
     * Error codes Cloudflare returns for invalid, malformed or insufficient credentials.
     */
    private const array AUTH_ERROR_CODES = [1000, 1001, 6003, 6111, 9103, 9106, 9109, 10000];

    /** @var array<string, string> Zone IDs keyed by zone name. */
    private array $zoneIds = [];

    public function __construct(
        private readonly HttpFactory $http,
        private readonly ConnectionConfig $config,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function config(): ConnectionConfig
    {
        return $this->config;
    }

    /**
     * Resolves a zone identifier.
     *
     * Accepts a 32-character zone ID, a zone name such as "example.com"
     * (looked up once and remembered) or null for the "zone_id" of the
     * connection.
     *
     * @throws InvalidConfiguration When no zone is given or the name is unknown.
     */
    public function zoneId(?string $zone = null): string
    {
        $zone ??= $this->config->zoneId ?? throw InvalidConfiguration::missingZone($this->config->name);
        $zone = strtolower(trim($zone));

        if (preg_match('/^[a-f0-9]{32}$/', $zone) === 1) {
            return $zone;
        }

        if (isset($this->zoneIds[$zone])) {
            return $this->zoneIds[$zone];
        }

        $rows = Values::rows($this->result('GET', 'zones', ['name' => $zone, 'per_page' => 5]));
        $id = Values::nullableString($rows[0] ?? [], 'id') ?? throw InvalidConfiguration::unknownZone($zone);

        return $this->zoneIds[$zone] = $id;
    }

    /**
     * Account identifier: the given one or the "account_id" of the connection.
     *
     * @throws InvalidConfiguration When neither is available.
     */
    public function accountId(?string $account = null): string
    {
        return $account ?? $this->config->accountId ?? throw InvalidConfiguration::missingAccount($this->config->name);
    }

    /**
     * Sends a request and returns the complete response envelope.
     *
     * @param string $path Path relative to /client/v4, e.g. "zones/{id}/dns_records".
     * @param array<string, mixed> $data JSON body for POST, PUT and PATCH; query for GET and DELETE.
     * @param array<string, mixed> $query Additional query parameters.
     * @return array<array-key, mixed>
     *
     * @throws AuthenticationException
     * @throws RateLimitException
     * @throws ApiException
     */
    public function send(string $method, string $path, array $data = [], array $query = []): array
    {
        $method = strtoupper($method);
        [$path, $operation] = $this->path($method, $path);
        $bodyless = in_array($method, ['GET', 'HEAD'], true) || ($method === 'DELETE' && $data === []);
        $query = array_filter($bodyless ? $data + $query : $query, static fn(mixed $item): bool => $item !== null);

        $options = $query === [] ? [] : ['query' => $query];

        if (! $bodyless) {
            $options['json'] = $data === [] ? new \stdClass() : $data;
        }

        return $this->envelope($operation, $this->dispatch($operation, $method, fn(PendingRequest $request): Response => $request->send($method, $path, $options)));
    }

    /**
     * Sends a request and returns the "result" member of the envelope.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $query
     */
    public function result(string $method, string $path, array $data = [], array $query = []): mixed
    {
        return $this->send($method, $path, $data, $query)['result'] ?? null;
    }

    /**
     * Fetches every page of a paginated list endpoint and returns all results.
     *
     * @param array<string, mixed> $query Filters; "page" and "per_page" are managed here.
     * @return list<array<array-key, mixed>>
     */
    public function all(string $path, array $query = [], int $perPage = 50, int $maxPages = 1000): array
    {
        $items = [];
        $page = 1;

        do {
            $envelope = $this->send('GET', $path, ['page' => $page, 'per_page' => $perPage] + $query);
            $rows = Values::rows($envelope['result'] ?? []);
            array_push($items, ...$rows);

            $info = is_array($envelope['result_info'] ?? null) ? $envelope['result_info'] : [];
            $totalPages = Values::nullableInt($info, 'total_pages');
            $page++;
        } while ($rows !== [] && ($totalPages === null ? count($rows) >= $perPage : $page <= $totalPages) && $page <= $maxPages);

        return $items;
    }

    /**
     * Sends a request that answers with plain text (e.g. a BIND zone export).
     *
     * @param array<string, mixed> $query
     */
    public function text(string $method, string $path, array $query = []): string
    {
        $method = strtoupper($method);
        [$path, $operation] = $this->path($method, $path);

        $response = $this->dispatch($operation, $method, fn(PendingRequest $request): Response => $request->send($method, $path, $query === [] ? [] : ['query' => $query]));

        if ($response->failed()) {
            $this->envelope($operation, $response);
        }

        return $response->body();
    }

    /**
     * Uploads a file as multipart/form-data and returns the "result" member.
     *
     * @param array<string, scalar> $fields Additional form fields.
     */
    public function upload(string $path, string $field, string $contents, string $filename, array $fields = []): mixed
    {
        [$path, $operation] = $this->path('POST', $path);

        $response = $this->dispatch($operation, 'POST', function (PendingRequest $request) use ($path, $field, $contents, $filename, $fields): Response {
            $request = $request->attach($field, $contents, $filename);

            return $request->post($path, array_map(static fn(bool|float|int|string $item): string => is_bool($item) ? ($item ? 'true' : 'false') : (string) $item, $fields));
        });

        return $this->envelope($operation, $response)['result'] ?? null;
    }

    /**
     * @param callable(PendingRequest): Response $send
     */
    private function dispatch(string $operation, string $method, callable $send): Response
    {
        $request = $this->request();

        // Cloudflare offers no idempotency keys, so only reads are safe to repeat after a transient failure.
        if (in_array($method, ['GET', 'HEAD'], true)) {
            $request = $this->config->retryPolicy()->apply($request);
        }

        try {
            return $send($request);
        } catch (ConnectionException $exception) {
            throw ApiException::transport($operation, $exception);
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function envelope(string $operation, Response $response): array
    {
        $payload = $response->json();

        if (! is_array($payload)) {
            if ($response->status() === 429) {
                throw RateLimitException::failed($operation, [], 429)->withRetryAfter(self::retryAfter($response));
            }

            throw ApiException::unexpectedResponse($operation, $response->status());
        }

        $errors = self::errors($payload);

        if ($response->status() === 429) {
            throw RateLimitException::failed($operation, $errors, 429, $payload)->withRetryAfter(self::retryAfter($response));
        }

        if ($response->status() === 401 || self::isAuthError($errors)) {
            throw AuthenticationException::failed($operation, $errors, $response->status(), $payload);
        }

        if ($response->failed() || ($payload['success'] ?? true) === false) {
            throw ApiException::failed($operation, $errors, $response->status(), $payload);
        }

        return $payload;
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return list<array{code: int, message: string}>
     */
    private static function errors(array $payload): array
    {
        $errors = [];

        foreach (Values::rows($payload['errors'] ?? []) as $error) {
            $message = Values::string($error, 'message', 'error');

            foreach (Values::rows($error['error_chain'] ?? []) as $chained) {
                $message .= ': ' . Values::string($chained, 'message');
            }

            $errors[] = ['code' => Values::int($error, 'code'), 'message' => $message];
        }

        return $errors;
    }

    /**
     * @param list<array{code: int, message: string}> $errors
     */
    private static function isAuthError(array $errors): bool
    {
        foreach ($errors as $error) {
            if (in_array($error['code'], self::AUTH_ERROR_CODES, true)) {
                return true;
            }
        }

        return false;
    }

    private static function retryAfter(Response $response): ?int
    {
        $header = $response->header('Retry-After');

        return is_numeric($header) ? (int) $header : null;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function path(string $method, string $path): array
    {
        $path = ltrim(preg_replace('#^/?client/v4/#', '', $path) ?? $path, '/');

        return [$path, $method . ' /' . $path];
    }

    private function request(): PendingRequest
    {
        $request = $this->http->createPendingRequest();

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'Cloudflare'));
        }

        return $request
            ->baseUrl($this->config->baseUrl . '/')
            ->withHeaders($this->config->authHeaders())
            ->acceptJson()
            ->withUserAgent('beziworld-laravel-cloudflare/1.0')
            ->timeout($this->config->timeout)
            ->connectTimeout($this->config->connectTimeout);
    }
}
