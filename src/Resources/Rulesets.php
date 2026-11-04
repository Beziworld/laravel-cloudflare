<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Resources;

use Beziworld\Cloudflare\Exceptions\ApiException;
use Beziworld\Cloudflare\Support\Values;

/**
 * Rulesets engine: WAF custom rules and other phase entry points of a zone.
 */
final class Rulesets extends Resource
{
    /**
     * Phase of WAF custom rules.
     */
    public const string CUSTOM_RULES = 'http_request_firewall_custom';

    /**
     * Entry point ruleset of a phase, or null when the phase has no ruleset yet.
     *
     * @return array<array-key, mixed>|null
     */
    public function entrypoint(?string $zone = null, string $phase = self::CUSTOM_RULES): ?array
    {
        try {
            return self::map($this->connection->result('GET', $this->zonePath($zone, 'rulesets/phases/' . $phase . '/entrypoint')));
        } catch (ApiException $exception) {
            if ($exception->httpStatus() === 404) {
                return null;
            }

            throw $exception;
        }
    }

    /**
     * Rules of a phase entry point.
     *
     * @return list<array<array-key, mixed>>
     */
    public function rules(?string $zone = null, string $phase = self::CUSTOM_RULES): array
    {
        return self::rows($this->entrypoint($zone, $phase)['rules'] ?? []);
    }

    /**
     * Replaces all rules of a phase entry point (creates the entry point when missing).
     *
     * @param list<array<string, mixed>> $rules Rules with expression, action and description.
     * @return array<array-key, mixed>
     */
    public function replace(?string $zone, array $rules, string $phase = self::CUSTOM_RULES): array
    {
        return self::map($this->connection->result('PUT', $this->zonePath($zone, 'rulesets/phases/' . $phase . '/entrypoint'), ['rules' => $rules]));
    }

    /**
     * Adds a WAF custom rule, e.g. addCustomRule('example.com', '(ip.src.country eq "XX")', 'block', 'Block XX').
     *
     * @param string $action e.g. block, managed_challenge, js_challenge, challenge, log, skip.
     * @param array<string, mixed> $extra Additional rule fields, e.g. ['action_parameters' => [...], 'enabled' => false].
     * @return array<array-key, mixed> The updated ruleset.
     */
    public function addCustomRule(?string $zone, string $expression, string $action = 'block', ?string $description = null, array $extra = []): array
    {
        $rule = array_filter(['expression' => $expression, 'action' => $action, 'description' => $description], static fn(?string $item): bool => $item !== null) + $extra;
        $entrypoint = $this->entrypoint($zone);

        if ($entrypoint === null) {
            return $this->replace($zone, [$rule]);
        }

        return self::map($this->connection->result('POST', $this->zonePath($zone, 'rulesets/' . Values::string($entrypoint, 'id') . '/rules'), $rule));
    }

    /**
     * @return array<array-key, mixed> The updated ruleset.
     */
    public function deleteRule(?string $zone, string $rulesetId, string $ruleId): array
    {
        return self::map($this->connection->result('DELETE', $this->zonePath($zone, 'rulesets/' . $rulesetId . '/rules/' . $ruleId)));
    }
}
