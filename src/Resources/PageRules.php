<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Resources;

/**
 * Page Rules (/zones/{zone_id}/pagerules).
 *
 * Page Rules are deprecated by Cloudflare in favour of Rules (redirect,
 * cache, configuration rules); this resource exists for zones that still
 * use them.
 */
final class PageRules extends Resource
{
    /**
     * @return list<array<array-key, mixed>>
     */
    public function list(?string $zone = null): array
    {
        return self::rows($this->connection->result('GET', $this->zonePath($zone, 'pagerules')));
    }

    /**
     * Creates a rule, e.g. create('example.com', 'example.com/admin*', [['id' => 'cache_level', 'value' => 'bypass']]).
     *
     * @param list<array<string, mixed>> $actions
     * @return array<array-key, mixed>
     */
    public function create(?string $zone, string $urlPattern, array $actions, int $priority = 1, string $status = 'active'): array
    {
        return self::map($this->connection->result('POST', $this->zonePath($zone, 'pagerules'), [
            'targets' => [['target' => 'url', 'constraint' => ['operator' => 'matches', 'value' => $urlPattern]]],
            'actions' => $actions,
            'priority' => $priority,
            'status' => $status,
        ]));
    }

    public function delete(?string $zone, string $id): void
    {
        $this->connection->send('DELETE', $this->zonePath($zone, 'pagerules/' . $id));
    }
}
