<?php

declare(strict_types=1);

use Beziworld\Cloudflare\ConnectionConfig;
use Beziworld\Cloudflare\Data\DnsRecord;
use Beziworld\Cloudflare\Data\IpRanges;
use Beziworld\Cloudflare\Data\TurnstileResult;
use Beziworld\Cloudflare\Data\Zone;
use Beziworld\Cloudflare\Exceptions\InvalidConfiguration;
use Beziworld\Cloudflare\Resources\AccessRules;

it('prefers the api token over the global api key', function (): void {
    expect(ConnectionConfig::fromArray('x', ['token' => 'T', 'email' => 'e@x.pl', 'key' => 'K'])->authHeaders())->toBe(['Authorization' => 'Bearer T'])
        ->and(ConnectionConfig::fromArray('x', ['email' => 'e@x.pl', 'key' => 'K'])->authHeaders())->toBe(['X-Auth-Email' => 'e@x.pl', 'X-Auth-Key' => 'K']);
});

it('requires credentials', function (array $config): void {
    expect(fn() => ConnectionConfig::fromArray('main', $config))->toThrow(InvalidConfiguration::class, 'needs a "token"');
})->with([
    [[]],
    [['email' => 'e@x.pl']],
    [['token' => '  ']],
]);

it('normalizes the base url and timeouts', function (): void {
    $config = ConnectionConfig::fromArray('x', ['token' => 'T', 'base_url' => 'https://proxy.example.com/client/v4/', 'timeout' => '0']);

    expect($config->baseUrl)->toBe('https://proxy.example.com/client/v4')->and($config->timeout)->toBe(30);
});

it('serialises dns records for requests', function (): void {
    expect((new DnsRecord('mx', 'example.com', 'mail.example.com', priority: 10, comment: 'Primary'))->toArray())
        ->toBe(['type' => 'MX', 'name' => 'example.com', 'content' => 'mail.example.com', 'ttl' => 1, 'priority' => 10, 'comment' => 'Primary'])
        ->and((new DnsRecord('SRV', '_sip._tcp', data: ['priority' => 10, 'weight' => 5, 'port' => 5060, 'target' => 'sip.example.com']))->toArray())
        ->not->toHaveKey('content');
});

it('hydrates zones, records, ranges and turnstile results', function (): void {
    $zone = Zone::fromArray(['id' => 'z1', 'name' => 'example.com', 'status' => 'active', 'paused' => false, 'name_servers' => ['a.ns.cloudflare.com'], 'account' => ['id' => 'acc'], 'plan' => ['name' => 'Free Website']]);
    $record = DnsRecord::fromArray(['id' => 'r1', 'type' => 'A', 'name' => 'www.example.com', 'content' => '192.0.2.1', 'ttl' => 300, 'proxied' => true, 'tags' => ['env:prod']]);
    $ranges = IpRanges::fromArray(['ipv4_cidrs' => ['173.245.48.0/20'], 'ipv6_cidrs' => ['2400:cb00::/32'], 'etag' => 'e']);
    $turnstile = TurnstileResult::fromArray(['success' => true, 'challenge_ts' => '2026-11-04T16:19:25.920Z', 'hostname' => 'example.com', 'error-codes' => [], 'action' => 'login']);

    expect($zone->isActive())->toBeTrue()
        ->and($zone->accountId)->toBe('acc')
        ->and($zone->plan)->toBe('Free Website')
        ->and($record->proxied)->toBeTrue()
        ->and($record->tags)->toBe(['env:prod'])
        ->and($ranges->all())->toBe(['173.245.48.0/20', '2400:cb00::/32'])
        ->and($turnstile->challengedAt?->format('Y-m-d'))->toBe('2026-11-04')
        ->and(TurnstileResult::fromArray(['success' => 'yes'])->success)->toBeFalse();
});

it('derives the access rule target from the value', function (string $value, string $target): void {
    expect(AccessRules::target($value))->toBe($target);
})->with([
    ['192.0.2.1', 'ip'],
    ['2001:db8::1', 'ip'],
    ['192.0.2.0/24', 'ip_range'],
    ['AS13335', 'asn'],
    ['PL', 'country'],
]);
