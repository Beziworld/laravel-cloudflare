<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\Cloudflare')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\Cloudflare\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\Cloudflare\Exceptions')
    ->toExtend('Beziworld\Cloudflare\Exceptions\CloudflareException')
    ->ignoring('Beziworld\Cloudflare\Exceptions\CloudflareException');
