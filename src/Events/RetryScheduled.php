<?php

declare(strict_types=1);

namespace Furni\Events;

/**
 * The attempt just reported is followed by another, after `waitSeconds`: a retry decision under
 * the profile (a transport failure or gateway error, a 429 `burst`/`ip`, a 503). It is not a
 * failure: if the retries run out, the logical request ends in {@see RequestFinished} with the
 * last status, or in {@see RequestFailed}.
 */
final readonly class RetryScheduled extends Event
{
    public function __construct(
        string $call,
        ?string $operation,
        string $method,
        string $url,
        /** The attempt that is being retried. */
        public int $attempt,
        /** `transport`, `rate` or `unavailable`. */
        public string $reason,
        public float $waitSeconds,
        public ?int $status,
    ) {
        parent::__construct($call, $operation, $method, $url);
    }

    public static function name(): string
    {
        return 'retry.scheduled';
    }

    public function toArray(): array
    {
        return [...parent::toArray(), 'attempt' => $this->attempt, 'reason' => $this->reason, 'waitSeconds' => $this->waitSeconds, 'status' => $this->status];
    }
}
