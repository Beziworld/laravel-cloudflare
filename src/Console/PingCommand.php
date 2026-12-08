<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Console;

use Beziworld\Cloudflare\CloudflareManager;
use Beziworld\Cloudflare\Exceptions\CloudflareException;
use Illuminate\Console\Command;

/**
 * Verifies the credentials of a connection with a read-only request.
 *
 * API tokens are checked with GET /user/tokens/verify, Global API Keys with GET /user.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'cloudflare:ping {connection? : Connection name from config/cloudflare.php; defaults to the default connection}';

    /** @var string */
    protected $description = 'Check the Cloudflare credentials and connection with a read-only request';

    public function handle(CloudflareManager $manager): int
    {
        $name = $this->argument('connection');
        $name = is_string($name) && $name !== '' ? $name : $manager->defaultConnection();

        try {
            $client = $manager->connection($name);

            if ($client->connection()->config()->token !== null) {
                $status = $client->verifyToken()['status'] ?? 'unknown';
                $details = sprintf('token %s', is_string($status) ? $status : 'unknown');
            } else {
                $client->api('GET', 'user');
                $details = 'Global API Key accepted';
            }
        } catch (CloudflareException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf('Connected to Cloudflare (connection "%s"): %s.', $name, $details));

        return self::SUCCESS;
    }
}
