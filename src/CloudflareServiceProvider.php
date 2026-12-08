<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare;

use Beziworld\Cloudflare\Console\IpsCommand;
use Beziworld\Cloudflare\Console\PingCommand;
use Beziworld\Cloudflare\Console\PurgeCommand;
use Beziworld\Cloudflare\Rules\Turnstile;
use Composer\InstalledVersions;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Validation\Factory as ValidationFactory;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Factory as ConcreteValidationFactory;
use Psr\Log\LoggerInterface;

/**
 * Registers the Cloudflare connection manager, the Turnstile client and
 * validation rule, the trusted proxies helper, the console commands and the
 * "about" section.
 */
final class CloudflareServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/cloudflare.php', 'cloudflare');

        $this->app->singleton(CloudflareManager::class, static function (Application $app): CloudflareManager {
            $config = $app->make(Config::class);
            $channel = $config->get('cloudflare.log.channel');
            $logger = is_string($channel) && $channel !== '' ? $app->make('log')->channel($channel) : null;

            return new CloudflareManager(
                $config,
                $app->make(HttpFactory::class),
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });

        $this->app->bind(CloudflareClient::class, static fn(Application $app): CloudflareClient => $app->make(CloudflareManager::class)->connection());

        $this->app->singleton(TurnstileClient::class, static function (Application $app): TurnstileClient {
            $config = $app->make(Config::class);
            $secret = $config->get('cloudflare.turnstile.secret_key');
            $timeout = $config->get('cloudflare.turnstile.timeout');

            return new TurnstileClient(
                $app->make(HttpFactory::class),
                is_string($secret) && $secret !== '' ? $secret : null,
                is_numeric($timeout) && (int) $timeout > 0 ? (int) $timeout : 10,
            );
        });

        $this->app->singleton(TrustedProxies::class, static function (Application $app): TrustedProxies {
            $config = $app->make(Config::class);
            $store = $config->get('cloudflare.trusted_proxies.cache_store');
            $ttl = $config->get('cloudflare.trusted_proxies.cache_ttl');
            $baseUrl = $config->get('cloudflare.base_url');

            return new TrustedProxies(
                $app->make(HttpFactory::class),
                $app->make(CacheFactory::class)->store(is_string($store) && $store !== '' ? $store : null),
                is_numeric($ttl) && (int) $ttl > 0 ? (int) $ttl : 86400,
                rtrim(is_string($baseUrl) && $baseUrl !== '' ? $baseUrl : ConnectionConfig::BASE_URL, '/') . '/ips',
            );
        });
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'cloudflare');

        $this->callAfterResolving(ValidationFactory::class, static function (ValidationFactory $validator): void {
            if ($validator instanceof ConcreteValidationFactory) {
                $validator->extend(
                    'turnstile',
                    static fn(string $attribute, mixed $value, array $parameters): bool => (new Turnstile(
                        action: isset($parameters[0]) && $parameters[0] !== '' ? $parameters[0] : null,
                        hostname: isset($parameters[1]) && $parameters[1] !== '' ? $parameters[1] : null,
                    ))->passes($value),
                    (string) trans('cloudflare::validation.turnstile'),
                );
            }
        });

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/cloudflare.php' => $this->app->configPath('cloudflare.php'),
            ], 'cloudflare-config');

            $this->publishes([
                __DIR__ . '/../resources/lang' => $this->app->langPath('vendor/cloudflare'),
            ], 'cloudflare-lang');

            $this->commands([PurgeCommand::class, IpsCommand::class, PingCommand::class]);
            $this->registerAboutSection();
        }
    }

    /**
     * Adds a "Cloudflare" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('Cloudflare', function (): array {
            $config = $this->app->make(Config::class);
            $filled = static fn(mixed $value): bool => is_string($value) && trim($value) !== '';
            $connections = $config->get('cloudflare.connections');
            $connections = is_array($connections) ? $connections : [];
            $default = $config->get('cloudflare.default');
            $default = is_string($default) && $default !== '' ? $default : 'default';
            $connection = is_array($connections[$default] ?? null) ? $connections[$default] : [];
            $credentials = $filled($connection['token'] ?? null) || ($filled($connection['email'] ?? null) && $filled($connection['key'] ?? null));

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-cloudflare')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-cloudflare')
                    : 'unknown',
                'Connections' => (string) count($connections),
                'Default connection' => $default,
                'Credentials' => $credentials ? '<fg=green;options=bold>CONFIGURED</>' : '<fg=yellow;options=bold>MISSING</>',
                'Turnstile' => $filled($config->get('cloudflare.turnstile.secret_key'))
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Log channel' => $filled($channel = $config->get('cloudflare.log.channel')) ? (string) $channel : 'none',
            ];
        });
    }
}
