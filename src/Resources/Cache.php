<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Resources;

/**
 * Cache purge (/zones/{zone_id}/purge_cache).
 *
 * Purges by URL are split into requests of at most $chunkSize URLs, the
 * per-request limit of most plans. Chunks are sent once each; a failed
 * chunk raises an exception and the remaining chunks are not sent.
 */
final class Cache extends Resource
{
    public const int DEFAULT_CHUNK_SIZE = 30;

    public function purgeEverything(?string $zone = null): void
    {
        $this->purge($zone, ['purge_everything' => true]);
    }

    /**
     * @param list<string> $urls Full URLs, e.g. "https://example.com/css/app.css".
     */
    public function purgeUrls(?string $zone, array $urls, int $chunkSize = self::DEFAULT_CHUNK_SIZE): void
    {
        $this->chunked($zone, 'files', $urls, $chunkSize);
    }

    /**
     * @param list<string> $tags Cache-Tag header values.
     */
    public function purgeTags(?string $zone, array $tags, int $chunkSize = self::DEFAULT_CHUNK_SIZE): void
    {
        $this->chunked($zone, 'tags', $tags, $chunkSize);
    }

    /**
     * @param list<string> $hosts e.g. ["images.example.com"].
     */
    public function purgeHosts(?string $zone, array $hosts, int $chunkSize = self::DEFAULT_CHUNK_SIZE): void
    {
        $this->chunked($zone, 'hosts', $hosts, $chunkSize);
    }

    /**
     * @param list<string> $prefixes URL prefixes without scheme, e.g. "example.com/blog/".
     */
    public function purgePrefixes(?string $zone, array $prefixes, int $chunkSize = self::DEFAULT_CHUNK_SIZE): void
    {
        $this->chunked($zone, 'prefixes', $prefixes, $chunkSize);
    }

    /**
     * @param list<string> $items
     */
    private function chunked(?string $zone, string $key, array $items, int $chunkSize): void
    {
        $items = array_values(array_unique($items));

        foreach (array_chunk($items, max(1, $chunkSize)) as $chunk) {
            $this->purge($zone, [$key => $chunk]);
        }
    }

    /**
     * @param array<string, mixed> $body
     */
    private function purge(?string $zone, array $body): void
    {
        $this->connection->send('POST', $this->zonePath($zone, 'purge_cache'), $body);
    }
}
