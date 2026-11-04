<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Console;

use Beziworld\Cloudflare\CloudflareManager;
use Beziworld\Cloudflare\Exceptions\CloudflareException;
use Illuminate\Console\Command;

/**
 * Purges the Cloudflare cache of a zone: everything, or selected URLs, tags, hosts or prefixes.
 */
final class PurgeCommand extends Command
{
    /** @var string */
    protected $signature = 'cloudflare:purge
        {zone? : Zone ID or name; defaults to zone_id of the connection}
        {--everything : Purge every cached file of the zone}
        {--url=* : Full URL to purge}
        {--tag=* : Cache-Tag to purge}
        {--host=* : Hostname to purge}
        {--prefix=* : URL prefix to purge, e.g. example.com/blog/}
        {--connection= : Connection name from config/cloudflare.php}
        {--force : Purge everything without confirmation}';

    /** @var string */
    protected $description = 'Purge the Cloudflare cache of a zone';

    public function handle(CloudflareManager $manager): int
    {
        $zone = $this->argument('zone');
        $zone = is_string($zone) && $zone !== '' ? $zone : null;
        $connection = $this->option('connection');

        $urls = self::strings($this->option('url'));
        $tags = self::strings($this->option('tag'));
        $hosts = self::strings($this->option('host'));
        $prefixes = self::strings($this->option('prefix'));
        $everything = $this->option('everything') === true;

        if (! $everything && $urls === [] && $tags === [] && $hosts === [] && $prefixes === []) {
            $this->components->error('Choose what to purge: --everything, --url, --tag, --host or --prefix.');

            return self::INVALID;
        }

        if ($everything && $this->option('force') !== true && ! $this->confirm('Purge every cached file of the zone?')) {
            $this->components->warn('Purge cancelled.');

            return self::FAILURE;
        }

        try {
            $cache = $manager->connection(is_string($connection) && $connection !== '' ? $connection : null)->cache();

            if ($everything) {
                $cache->purgeEverything($zone);
            }

            if ($urls !== []) {
                $cache->purgeUrls($zone, $urls);
            }

            if ($tags !== []) {
                $cache->purgeTags($zone, $tags);
            }

            if ($hosts !== []) {
                $cache->purgeHosts($zone, $hosts);
            }

            if ($prefixes !== []) {
                $cache->purgePrefixes($zone, $prefixes);
            }
        } catch (CloudflareException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info($everything ? 'The whole cache was purged.' : sprintf(
            'Purged %d URL(s), %d tag(s), %d host(s) and %d prefix(es).',
            count($urls),
            count($tags),
            count($hosts),
            count($prefixes),
        ));

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, static fn(mixed $item): bool => is_string($item) && $item !== '')) : [];
    }
}
