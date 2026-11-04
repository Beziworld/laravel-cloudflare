<?php

declare(strict_types=1);

use Beziworld\Cloudflare\Exceptions\InvalidConfiguration;
use Beziworld\Cloudflare\Facades\Turnstile;
use Beziworld\Cloudflare\Rules\Turnstile as TurnstileRule;
use Beziworld\Cloudflare\TurnstileClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

it('posts the secret, token and visitor ip to siteverify', function (): void {
    Http::fake([TurnstileClient::SITEVERIFY_URL => Http::response(['success' => true, 'hostname' => 'example.com', 'challenge_ts' => '2026-11-04T16:19:25.920Z', 'error-codes' => [], 'action' => 'login'])]);

    $result = Turnstile::verify('token-123', '203.0.113.7', 'b7e8c9d0-1111-4a2b-9c3d-123456789abc');

    expect($result->success)->toBeTrue()->and($result->action)->toBe('login');

    Http::assertSent(fn(Request $request): bool => $request->url() === TurnstileClient::SITEVERIFY_URL
        && $request->isForm()
        && ($request->data()['secret'] ?? null) === 'TURNSTILE-SECRET'
        && ($request->data()['response'] ?? null) === 'token-123'
        && ($request->data()['remoteip'] ?? null) === '203.0.113.7'
        && ($request->data()['idempotency_key'] ?? null) === 'b7e8c9d0-1111-4a2b-9c3d-123456789abc'
        && ! $request->hasHeader('Authorization'));
});

it('returns the error codes of failed validations', function (): void {
    Http::fake(['*' => Http::response(['success' => false, 'error-codes' => ['timeout-or-duplicate']])]);

    expect(Turnstile::verify('used-token')->errorCodes)->toBe(['timeout-or-duplicate']);
});

it('does not call siteverify for empty or oversized tokens', function (): void {
    Http::fake();

    expect(Turnstile::verify('')->errorCodes)->toBe(['missing-input-response'])
        ->and(Turnstile::verify(null)->errorCodes)->toBe(['missing-input-response'])
        ->and(Turnstile::verify(str_repeat('a', 2049))->errorCodes)->toBe(['invalid-input-response']);

    Http::assertNothingSent();
});

it('fails closed when siteverify is unreachable', function (): void {
    Http::fake(fn() => throw new ConnectionException('timeout'));

    $result = Turnstile::verify('token');

    expect($result->success)->toBeFalse()->and($result->errorCodes)->toBe(['internal-error']);
});

it('requires a secret key', function (): void {
    config()->set('cloudflare.turnstile.secret_key', null);
    app()->forgetInstance(TurnstileClient::class);
    Turnstile::clearResolvedInstances();

    expect(fn() => Turnstile::verify('token'))->toThrow(InvalidConfiguration::class, 'Turnstile secret key');
});

it('validates with the rule object using the request ip', function (): void {
    Http::fake(['*' => Http::response(['success' => true, 'hostname' => 'example.com', 'action' => 'login', 'error-codes' => []])]);
    $this->app['request']->server->set('REMOTE_ADDR', '198.51.100.23');

    $validator = Validator::make(['cf-turnstile-response' => 'token'], ['cf-turnstile-response' => ['required', new TurnstileRule(action: 'login')]]);

    expect($validator->passes())->toBeTrue();

    Http::assertSent(fn(Request $request): bool => ($request->data()['remoteip'] ?? null) === '198.51.100.23');
});

it('fails the rule on a different action or hostname', function (): void {
    Http::fake(['*' => Http::response(['success' => true, 'hostname' => 'evil.example', 'action' => 'signup', 'error-codes' => []])]);

    expect(Validator::make(['t' => 'x'], ['t' => new TurnstileRule(action: 'login')])->fails())->toBeTrue()
        ->and(Validator::make(['t' => 'x'], ['t' => new TurnstileRule(hostname: 'example.com')])->fails())->toBeTrue();
});

it('translates the failure message', function (): void {
    Http::fake(['*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);

    $rule = new TurnstileRule();
    $validator = Validator::make(['t' => 'bad'], ['t' => $rule]);

    expect($validator->errors()->first('t'))->toBe('The security check failed. Please try again.')
        ->and($rule->result()?->errorCodes)->toBe(['invalid-input-response']);

    app()->setLocale('pl');

    expect(Validator::make(['t' => 'bad'], ['t' => new TurnstileRule()])->errors()->first('t'))
        ->toBe('Weryfikacja zabezpieczająca nie powiodła się. Spróbuj ponownie.');
});

it('supports the string rule with an expected action', function (): void {
    Http::fake(['*' => Http::response(['success' => true, 'action' => 'contact', 'error-codes' => []])]);

    expect(Validator::make(['t' => 'x'], ['t' => 'turnstile'])->passes())->toBeTrue()
        ->and(Validator::make(['t' => 'x'], ['t' => 'turnstile:contact'])->passes())->toBeTrue()
        ->and(Validator::make(['t' => 'x'], ['t' => 'turnstile:login'])->errors()->first('t'))->toBe('The security check failed. Please try again.');
});
