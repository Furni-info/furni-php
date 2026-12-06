<?php

declare(strict_types=1);

namespace Furni\Execution;

use Furni\Cache\CacheStatus;

/**
 * One logical request an operation made, with every attempt it took. `status` and `requestId`
 * are the final attempt's; `cost` sums what the server reported across all attempts. URLs never
 * contain the API key (it travels in a header, which is never recorded).
 *
 * A step served from the cache (`cache === CacheStatus::Hit`) has no attempts and no cost; its
 * `requestId` is the stored representation's original one. A revalidated step's attempts show
 * the 304 (charged) while `status` is the reused representation's.
 *
 * A **coalesced** step shared another caller's in-flight request (`sharedRequestId`): it made no
 * dispatch of its own, so its attempts are that request's, listed for explanation, and it is
 * counted in neither `network` nor `cost` (the physical request is counted once, by its leader).
 *
 * `role` says why the request was made: "root", "root page 2", "relation HotelData::Presence",
 * "relation …, continuation page".
 */
final readonly class ExecutionStep
{
    /**
     * @param list<Attempt> $attempts in order; the last one produced the outcome
     */
    public function __construct(
        public ?string $operation,
        public ?string $url,
        public int $status,
        public ?string $requestId,
        public ?int $cost,
        public ?float $durationMs,
        public array $attempts,
        public ?CacheStatus $cache = null,
        public ?string $role = null,
        public bool $coalesced = false,
        public ?string $sharedRequestId = null,
    ) {}

    /**
     * @param list<Attempt> $attempts
     */
    public static function of(?string $operation, ?string $url, int $status, ?string $requestId, array $attempts, ?CacheStatus $cache = null, bool $coalesced = false): self
    {
        $cost = null;
        $duration = null;
        foreach ($attempts as $attempt) {
            if ($attempt->cost !== null) {
                $cost = ($cost ?? 0) + $attempt->cost;
            }
            if ($attempt->durationMs !== null) {
                $duration = ($duration ?? 0.0) + $attempt->durationMs;
            }
        }

        // A coalesced caller made no transfer of its own: no cost, and no timings (null, never the leader's).
        $attempts = $coalesced ? array_map(static fn(Attempt $a): Attempt => $a->withoutTimings(), $attempts) : $attempts;

        return new self($operation, $url, $status, $requestId, $coalesced ? 0 : $cost, $duration, $attempts, $cache, null, $coalesced, $coalesced ? $requestId : null);
    }

    public function withRole(string $role): self
    {
        return new self($this->operation, $this->url, $this->status, $this->requestId, $this->cost, $this->durationMs, $this->attempts, $this->cache, $role, $this->coalesced, $this->sharedRequestId);
    }

    /** Attempts this step dispatched itself (none for cache hits and coalesced steps). */
    public function dispatched(): int
    {
        return $this->coalesced ? 0 : count($this->attempts);
    }
}
