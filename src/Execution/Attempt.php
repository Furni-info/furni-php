<?php

declare(strict_types=1);

namespace Furni\Execution;

/**
 * One dispatched attempt of a logical request: what came back (a status, or a transport
 * failure), what it cost, and, when it was retried, why and after how long a wait.
 */
final readonly class Attempt
{
    /**
     * @param 'transport'|'rate'|'unavailable'|null $retryReason why another attempt followed
     */
    public function __construct(
        public int $number,
        public ?int $status,
        public ?string $requestId,
        public ?int $cost,
        public ?float $durationMs,
        public ?string $failure = null,
        public ?string $retryReason = null,
        public ?float $waitAfterSeconds = null,
        /** Where the transfer's time went; null when unknown (no ext-curl, no transfer of its own). */
        public ?\Furni\Http\TransferTimings $timings = null,
    ) {}

    /**
     * The same attempt, marked as followed by a retry after `$wait` seconds.
     *
     * @param 'transport'|'rate'|'unavailable' $reason
     */
    public function retriedAfter(string $reason, float $wait): self
    {
        return new self($this->number, $this->status, $this->requestId, $this->cost, $this->durationMs, $this->failure, $reason, $wait, $this->timings);
    }

    /**
     * The same attempt without its timings: what a coalesced caller reports, since it made no
     * transfer of its own.
     *
     * @internal
     */
    public function withoutTimings(): self
    {
        return new self($this->number, $this->status, $this->requestId, $this->cost, $this->durationMs, $this->failure, $this->retryReason, $this->waitAfterSeconds);
    }
}
