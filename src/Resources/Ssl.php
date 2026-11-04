<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Resources;

use InvalidArgumentException;

/**
 * SSL/TLS settings and edge certificates of a zone.
 */
final class Ssl extends Resource
{
    /**
     * Encryption modes accepted by the "ssl" zone setting.
     */
    public const array MODES = ['off', 'flexible', 'full', 'strict'];

    /**
     * Current encryption mode: off, flexible, full or strict.
     */
    public function mode(?string $zone = null): string
    {
        $mode = (new Zones($this->connection))->setting($zone, 'ssl');

        return is_string($mode) ? $mode : 'off';
    }

    /**
     * @param string $mode One of: off, flexible, full, strict ("Full (strict)").
     */
    public function setMode(?string $zone, string $mode): void
    {
        if (! in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException(sprintf('Unknown SSL mode "%s"; use one of: %s.', $mode, implode(', ', self::MODES)));
        }

        (new Zones($this->connection))->updateSetting($zone, 'ssl', $mode);
    }

    public function alwaysUseHttps(?string $zone = null, bool $enabled = true): void
    {
        (new Zones($this->connection))->updateSetting($zone, 'always_use_https', $enabled ? 'on' : 'off');
    }

    /**
     * @param string $version One of: 1.0, 1.1, 1.2, 1.3.
     */
    public function minTlsVersion(?string $zone, string $version): void
    {
        (new Zones($this->connection))->updateSetting($zone, 'min_tls_version', $version);
    }

    /**
     * Edge certificate packs (Universal, Advanced, custom hostnames).
     *
     * @return list<array<array-key, mixed>>
     */
    public function certificatePacks(?string $zone = null, string $status = 'all'): array
    {
        return self::rows($this->connection->result('GET', $this->zonePath($zone, 'ssl/certificate_packs'), ['status' => $status]));
    }

    /**
     * Whether Universal SSL is enabled for the zone.
     */
    public function universalEnabled(?string $zone = null): bool
    {
        return (self::map($this->connection->result('GET', $this->zonePath($zone, 'ssl/universal/settings')))['enabled'] ?? false) === true;
    }

    public function setUniversal(?string $zone, bool $enabled): void
    {
        $this->connection->send('PATCH', $this->zonePath($zone, 'ssl/universal/settings'), ['enabled' => $enabled]);
    }
}
