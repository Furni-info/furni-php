<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use DateTimeImmutable;
use DateTimeZone;
use Furni\RateLimit\RetryAfter;

/**
 * `Retry-After` in seconds: the header wins (it is what HTTP intermediaries honour), the problem's
 * `retry_after_s` mirror is the fallback. Null when the server gave neither. {@see RetryableException}.
 *
 * @internal
 */
trait HasRetryAfter
{
    public function retryAfter(): ?int
    {
        return RetryAfter::seconds($this->response()->headers(), $this->problem()?->retryAfterSeconds, $this->received());
    }

    public function retryAt(): ?DateTimeImmutable
    {
        $seconds = $this->retryAfter();

        return $seconds === null ? null : $this->received()->add(new \DateInterval("PT{$seconds}S"));
    }

    private function received(): DateTimeImmutable
    {
        return $this->response()->receivedAt() ?? new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
