<?php

declare(strict_types=1);

namespace Furni\Events;

/**
 * One **physical** attempt was dispatched and came back: with an HTTP status, or with a transport
 * failure (`failure`, status null). Emitted once per dispatch, by the stage that makes it, so a
 * dispatch is never counted twice: cache hits and coalesced joins emit none.
 *
 * `cost` is the attempt's `X-RateLimit-Cost` (null: not reported). A 304 revalidation is an
 * attempt like any other, and is charged.
 */
final readonly class AttemptFinished extends Event
{
    public function __construct(
        string $call,
        ?string $operation,
        string $method,
        string $url,
        /** 1 for the first attempt of the logical request, 2 for its first retry… */
        public int $attempt,
        public ?int $status,
        /** Furni.info's X-Request-Id for this attempt. */
        public ?string $requestId,
        public ?int $cost,
        public ?float $durationMs,
        /** Why no response arrived (connect, TLS, timeout…), scrubbed of secrets. */
        public ?string $failure = null,
        /** Where the transfer's time went (DNS, connect, TLS, first byte); null when unknown. */
        public ?\Furni\Http\TransferTimings $timings = null,
    ) {
        parent::__construct($call, $operation, $method, $url);
    }

    public static function name(): string
    {
        return 'attempt.finished';
    }

    public function toArray(): array
    {
        return [...parent::toArray(), 'attempt' => $this->attempt, 'status' => $this->status, 'requestId' => $this->requestId, 'cost' => $this->cost, 'durationMs' => $this->durationMs, 'failure' => $this->failure,
            'dnsMs' => $this->timings?->dnsMs, 'connectMs' => $this->timings?->connectMs, 'tlsMs' => $this->timings?->tlsMs, 'firstByteMs' => $this->timings?->firstByteMs];
    }
}
