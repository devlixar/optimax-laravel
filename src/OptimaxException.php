<?php

namespace Devlixar\Optimax;

use RuntimeException;

/**
 * An API call that did not succeed. $errorCode is the API's "code" field,
 * for example: invalid_key, plan_required, quota_exceeded,
 * crawl_in_progress, invalid_url, not_ready, not_configured.
 */
class OptimaxException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode = 'error',
        public readonly int $status = 0,
    ) {
        parent::__construct($message, $status);
    }
}
