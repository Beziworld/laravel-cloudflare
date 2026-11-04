<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Console;

use Beziworld\Cloudflare\Exceptions\CloudflareException;
use Beziworld\Cloudflare\TrustedProxies;
use Illuminate\Console\Command;

/**
 * Shows the cached Cloudflare edge IP ranges or refreshes them (e.g. from the scheduler).
 */
final class IpsCommand extends Command
{
    /** @var string */
    protected $signature = 'cloudflare:ips {--refresh : Fetch the ranges from Cloudflare and update the cache}';

    /** @var string */
    protected $description = 'Show or refresh the cached Cloudflare IP ranges used for trusted proxies';

    public function handle(TrustedProxies $proxies): int
    {
        if ($this->option('refresh') === true) {
            try {
                $ranges = $proxies->refresh()->all();
            } catch (CloudflareException $exception) {
                $this->components->error($exception->getMessage());

                return self::FAILURE;
            }

            $this->components->info(sprintf('Cached %d Cloudflare IP ranges.', count($ranges)));
        } else {
            $ranges = $proxies->ranges();
        }

        foreach ($ranges as $range) {
            $this->line($range);
        }

        return self::SUCCESS;
    }
}
