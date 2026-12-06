<?php

declare(strict_types=1);

namespace Furni\Exceptions;

/**
 * 429: a rate limit refused the request.
 *
 * {@see layer()} names the limit that tripped (`burst`, `ip`, `daily`, `streams`, `upstream`), or is
 * null when the 429 came without a Furni.info problem body (for example from a front proxy).
 * {@see retryAfter()} is the server's `Retry-After` in seconds.
 */
final class RateLimitExceededException extends FurniApiException implements RetryableException
{
    use HasRetryAfter;

    public function layer(): ?string
    {
        return $this->problem()?->layer;
    }
}
