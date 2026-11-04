<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Exceptions;

/**
 * Raised when Cloudflare rejects the API token or the Global API Key, or
 * when the token lacks the permission required by the request.
 *
 * Requests are never retried after this error.
 */
final class AuthenticationException extends ApiException {}
