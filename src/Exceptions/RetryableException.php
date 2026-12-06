<?php

declare(strict_types=1);

namespace Furni\Exceptions;

use DateTimeImmutable;

/**
 * A refusal that ends with time: the server said, or may say, when to try again. Implemented by
 * {@see RateLimitExceededException} (429) and {@see TemporarilyUnavailableException} (503). It says
 * *when*, not *whether*: a `daily` or `upstream` rate limit can mean hours, and waiting is your call.
 *
 * ```php
 * } catch (RetryableException $e) {
 *     $notice = $e->retryAfter() === null ? 'Try again later.' : "Try again in {$e->retryAfter()} s.";
 * }
 * ```
 *
 * Not implemented by `QuotaExceededException` (a full resource quota: waiting does not help) nor
 * by `TransportException` (no answer, so no advice).
 */
interface RetryableException extends FurniException
{
    /** Seconds the server asked to wait (`Retry-After`, else the problem's `retry_after_s`); null when it gave neither. */
    public function retryAfter(): ?int;

    /** When that wait ends, counted from the response's receipt; null when retryAfter() is. */
    public function retryAt(): ?DateTimeImmutable;
}
