<?php

declare(strict_types=1);

namespace Beziworld\Cloudflare\Exceptions;

use RuntimeException;

/**
 * Base exception for every error raised by the Cloudflare integration.
 */
class CloudflareException extends RuntimeException {}
